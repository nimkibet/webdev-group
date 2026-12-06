<?php
// dashboards/provider_dashboard.php
// Provider dashboard: verification badge, KPIs, listing CRUD, accept/complete/reject orders.
// Owner: Patience Njoki (Member 5) | Branch: feat/visitor-provider-dashboards

// DB connection + BASE_URL first, then auth helpers.
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/auth_guard.php';

// RBAC: providers only.
requireRole(['provider']);

$userId = (int) $_SESSION['user_id'];

// If your listings table uses different column names, change ONLY these two constants.
const LISTING_TITLE_COL = 'title';
const LISTING_DESC_COL  = 'description';

// Allowed categories (note: 'experience' is singular in the DB) and their default SVG image.
const CATEGORY_IMAGES = [
    'accommodation' => 'assets/images/accommodation.svg',
    'food'          => 'assets/images/food.svg',
    'transport'     => 'assets/images/transport.svg',
    'experience'    => 'assets/images/experiences.svg',
];

function dash_flash(string $type, string $msg): void
{
    $_SESSION['dash_flash'] = ['type' => $type, 'msg' => $msg];
}

function redirect_self(): void
{
    header('Location: ' . BASE_URL . '/dashboards/provider_dashboard.php');
    exit;
}

// Load this user's provider row (gives provider_id, verification_status, license_no).
$stmt = $pdo->prepare("SELECT * FROM providers WHERE user_id = :uid");
$stmt->execute([':uid' => $userId]);
$provider = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$provider) {
    // A user with role 'provider' but no providers row is a data problem; stop safely.
    http_response_code(403);
    exit('Provider profile not found. Please contact the administrator.');
}
$pid = (int) $provider['provider_id'];

// ---------------------------------------------------------------------------
// POST handling
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF check on every state-changing request.
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        dash_flash('danger', 'Security token invalid or expired. Please try again.');
        redirect_self();
    }

    $action = $_POST['action'] ?? '';

    // ---- Create or update a listing ---------------------------------------------
    if ($action === 'save_listing') {
        $lid      = (int) ($_POST['listing_id'] ?? 0);          // 0 = create, >0 = edit
        $title    = trim($_POST['title'] ?? '');
        $desc     = trim($_POST['description'] ?? '');
        $category = $_POST['category'] ?? '';
        $price    = $_POST['price'] ?? '';

        // Server-side validation: required title, known category, positive numeric price.
        if ($title === '' || !isset(CATEGORY_IMAGES[$category]) || !is_numeric($price) || (float) $price <= 0) {
            dash_flash('danger', 'Enter a title, a valid category and a price greater than 0.');
            redirect_self();
        }

        if ($lid === 0) {
            // CREATE: provider_id comes from the session/DB, never from the form.
            $stmt = $pdo->prepare(
                "INSERT INTO listings (provider_id, " . LISTING_TITLE_COL . ", " . LISTING_DESC_COL . ",
                                       category, price, image_path, availability_status)
                 VALUES (:pid, :title, :descr, :cat, :price, :img, 'available')"
            );
            $stmt->execute([
                ':pid' => $pid, ':title' => $title, ':descr' => $desc, ':cat' => $category,
                ':price' => $price, ':img' => CATEGORY_IMAGES[$category],
            ]);
            dash_flash('success', 'Listing created.');
        } else {
            // UPDATE: the WHERE clause includes provider_id so nobody can edit another provider's listing.
            $stmt = $pdo->prepare(
                "UPDATE listings SET " . LISTING_TITLE_COL . " = :title, " . LISTING_DESC_COL . " = :descr,
                        category = :cat, price = :price, image_path = :img
                 WHERE listing_id = :lid AND provider_id = :pid"
            );
            $stmt->execute([
                ':title' => $title, ':descr' => $desc, ':cat' => $category, ':price' => $price,
                ':img' => CATEGORY_IMAGES[$category], ':lid' => $lid, ':pid' => $pid,
            ]);
            dash_flash('success', 'Listing updated.');
        }
    }

    // ---- Toggle available / unavailable -------------------------------------------
    elseif ($action === 'toggle_listing') {
        $stmt = $pdo->prepare(
            "UPDATE listings
             SET availability_status = IF(availability_status = 'available', 'unavailable', 'available')
             WHERE listing_id = :lid AND provider_id = :pid"
        );
        $stmt->execute([':lid' => (int) ($_POST['listing_id'] ?? 0), ':pid' => $pid]);
        dash_flash('success', 'Availability changed.');
    }

    // ---- Delete a listing ---------------------------------------------------------
    elseif ($action === 'delete_listing') {
        try {
            $stmt = $pdo->prepare("DELETE FROM listings WHERE listing_id = :lid AND provider_id = :pid");
            $stmt->execute([':lid' => (int) ($_POST['listing_id'] ?? 0), ':pid' => $pid]);
            dash_flash($stmt->rowCount() ? 'success' : 'warning',
                       $stmt->rowCount() ? 'Listing deleted.' : 'Listing not found.');
        } catch (PDOException $ex) {
            // Foreign keys block deleting a listing that already appears in bookings.
            dash_flash('warning', 'This listing has bookings and cannot be deleted. Mark it Unavailable instead.');
        }
    }

    // ---- Accept / Complete / Reject an incoming booking ----------------------------
    elseif ($action === 'booking_action') {
        $bid = (int) ($_POST['booking_id'] ?? 0);
        $do  = $_POST['do'] ?? '';

        // Allowed transitions: [statuses it may start from, status it moves to].
        $rules = [
            'accept'   => [['pending'],              'confirmed'],
            'complete' => [['confirmed'],            'completed'],
            'reject'   => [['pending', 'confirmed'], 'cancelled'],
        ];
        if (!isset($rules[$do])) {
            dash_flash('danger', 'Unknown action.');
            redirect_self();
        }
        [$from, $to] = $rules[$do];

        // One named placeholder per allowed "from" status.
        $params = [':to' => $to, ':bid' => $bid, ':pid' => $pid];
        $ph = [];
        foreach ($from as $i => $status) {
            $ph[] = ':s' . $i;
            $params[':s' . $i] = $status;
        }

        // Ownership check: the booking must contain at least one of MY listings.
        $stmt = $pdo->prepare(
            "UPDATE bookings SET booking_status = :to
             WHERE booking_id = :bid AND booking_status IN (" . implode(',', $ph) . ")
               AND EXISTS (SELECT 1 FROM booking_items bi
                           JOIN listings l ON l.listing_id = bi.listing_id
                           WHERE bi.booking_id = bookings.booking_id AND l.provider_id = :pid)"
        );
        $stmt->execute($params);
        dash_flash($stmt->rowCount() ? 'success' : 'warning',
                   $stmt->rowCount() ? 'Booking updated to ' . $to . '.' : 'That booking cannot be changed this way.');
    }

    redirect_self();
}

// ---------------------------------------------------------------------------
// Data for display
// ---------------------------------------------------------------------------

// My listings.
$stmt = $pdo->prepare(
    "SELECT listing_id, " . LISTING_TITLE_COL . " AS listing_title, " . LISTING_DESC_COL . " AS listing_desc,
            category, price, availability_status
     FROM listings WHERE provider_id = :pid ORDER BY listing_id DESC"
);
$stmt->execute([':pid' => $pid]);
$listings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// If ?edit=ID is present, load that listing (only if it is mine) to pre-fill the form.
$editing = null;
if (isset($_GET['edit'])) {
    foreach ($listings as $l) {
        if ((int) $l['listing_id'] === (int) $_GET['edit']) { $editing = $l; }
    }
}

// Incoming order lines for MY listings only.
$stmt = $pdo->prepare(
    "SELECT b.booking_id, b.booking_reference, b.booking_status, b.created_at,
            bi.quantity, bi.subtotal, bi.service_date, l." . LISTING_TITLE_COL . " AS listing_title
     FROM bookings b
     JOIN booking_items bi ON bi.booking_id = b.booking_id
     JOIN listings l ON l.listing_id = bi.listing_id
     WHERE l.provider_id = :pid
     ORDER BY b.booking_id DESC"
);
$stmt->execute([':pid' => $pid]);
$orders = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $orders[$row['booking_id']]['info'] = $row;        // booking-level fields
    $orders[$row['booking_id']]['lines'][] = $row;     // line items that belong to me
}

// Money: gross (100%) and net payout (90%) come from the commissions table.
$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(gross_amount), 0) AS gross, COALESCE(SUM(provider_payout), 0) AS net
     FROM commissions WHERE provider_id = :pid"
);
$stmt->execute([':pid' => $pid]);
$money = $stmt->fetch(PDO::FETCH_ASSOC);

// Verification badge colour.
$vs = $provider['verification_status'];
$vsClass = ['verified' => 'success', 'pending' => 'warning text-dark', 'rejected' => 'danger'][$vs] ?? 'secondary';

$flash = $_SESSION['dash_flash'] ?? null;
unset($_SESSION['dash_flash']);

$pageTitle = 'Provider Dashboard';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>
<div class="container my-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">Provider Dashboard</h1>
        <div>
            <span class="badge bg-<?= $vsClass ?> fs-6"><?= e(ucfirst($vs)) ?></span>
            <small class="text-muted ms-2">Licence: <?= e($provider['license_no']) ?></small>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div>
    <?php endif; ?>
    <?php if ($vs !== 'verified'): ?>
        <div class="alert alert-warning">Your business is not verified yet. An administrator must verify it before visitors see the verified badge.</div>
    <?php endif; ?>

    <!-- KPI cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="card text-center"><div class="card-body">
            <div class="text-muted small">Listings</div><div class="fs-3"><?= count($listings) ?></div></div></div></div>
        <div class="col-6 col-md-3"><div class="card text-center"><div class="card-body">
            <div class="text-muted small">Incoming Orders</div><div class="fs-3"><?= count($orders) ?></div></div></div></div>
        <div class="col-6 col-md-3"><div class="card text-center"><div class="card-body">
            <div class="text-muted small">Gross Sales (100%)</div><div class="fs-5"><?= e(format_kes($money['gross'])) ?></div></div></div></div>
        <div class="col-6 col-md-3"><div class="card text-center"><div class="card-body">
            <div class="text-muted small">Net Payout (90%)</div><div class="fs-5"><?= e(format_kes($money['net'])) ?></div></div></div></div>
    </div>

    <!-- Create / edit listing -->
    <div class="card mb-4">
        <div class="card-header"><?= $editing ? 'Edit Listing' : 'Add New Listing' ?></div>
        <div class="card-body">
            <form method="POST" class="row g-2">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="save_listing">
                <input type="hidden" name="listing_id" value="<?= $editing ? (int) $editing['listing_id'] : 0 ?>">
                <div class="col-md-4">
                    <input name="title" class="form-control" placeholder="Title" required maxlength="150"
                           value="<?= e($editing['listing_title'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <select name="category" class="form-select" required>
                        <?php foreach (array_keys(CATEGORY_IMAGES) as $c): ?>
                            <option value="<?= e($c) ?>" <?= ($editing['category'] ?? '') === $c ? 'selected' : '' ?>><?= e(ucfirst($c)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <input name="price" type="number" step="0.01" min="1" class="form-control" placeholder="Price (KES)" required
                           value="<?= e($editing['price'] ?? '') ?>">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button class="btn btn-success flex-grow-1"><?= $editing ? 'Update' : 'Add' ?></button>
                    <?php if ($editing): ?><a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/dashboards/provider_dashboard.php">Cancel</a><?php endif; ?>
                </div>
                <div class="col-12">
                    <textarea name="description" rows="2" class="form-control" placeholder="Description"><?= e($editing['listing_desc'] ?? '') ?></textarea>
                </div>
            </form>
        </div>
    </div>

    <!-- My listings table -->
    <h2 class="h5">My Listings</h2>
    <div class="table-responsive mb-4">
        <table class="table table-sm align-middle">
            <thead><tr><th>Title</th><th>Category</th><th>Price</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($listings as $l): ?>
                <tr>
                    <td><?= e($l['listing_title']) ?></td>
                    <td><?= e(ucfirst($l['category'])) ?></td>
                    <td><?= e(format_kes($l['price'])) ?></td>
                    <td><span class="badge bg-<?= $l['availability_status'] === 'available' ? 'success' : 'secondary' ?>"><?= e($l['availability_status']) ?></span></td>
                    <td class="text-end">
                        <a class="btn btn-sm btn-outline-primary" href="?edit=<?= (int) $l['listing_id'] ?>">Edit</a>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="toggle_listing">
                            <input type="hidden" name="listing_id" value="<?= (int) $l['listing_id'] ?>">
                            <button class="btn btn-sm btn-outline-secondary">Toggle</button>
                        </form>
                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this listing?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete_listing">
                            <input type="hidden" name="listing_id" value="<?= (int) $l['listing_id'] ?>">
                            <button class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$listings): ?><tr><td colspan="5" class="text-muted">No listings yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Incoming orders -->
    <h2 class="h5">Incoming Orders</h2>
    <?php if (!$orders): ?><div class="alert alert-info">No orders yet.</div><?php endif; ?>
    <?php foreach ($orders as $bid => $o): $info = $o['info']; $st = $info['booking_status']; ?>
        <div class="card mb-3">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <strong><?= e($info['booking_reference']) ?></strong>
                    <span class="badge bg-secondary ms-2"><?= e(ucfirst($st)) ?></span>
                    <small class="text-muted ms-2"><?= e($info['created_at']) ?></small>
                </div>
                <div class="d-flex gap-2">
                    <?php
                    // Which buttons make sense for each status.
                    $buttons = ['pending' => ['accept' => 'success', 'reject' => 'danger'],
                                'confirmed' => ['complete' => 'primary', 'reject' => 'danger']][$st] ?? [];
                    foreach ($buttons as $do => $colour): ?>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="booking_action">
                            <input type="hidden" name="booking_id" value="<?= (int) $bid ?>">
                            <input type="hidden" name="do" value="<?= e($do) ?>">
                            <button class="btn btn-sm btn-<?= $colour ?>"><?= e(ucfirst($do)) ?></button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>
            <ul class="list-group list-group-flush">
                <?php foreach ($o['lines'] as $ln): ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <span><?= e($ln['listing_title']) ?> &times; <?= (int) $ln['quantity'] ?>
                            <?php if (!empty($ln['service_date'])): ?><small class="text-muted">(<?= e($ln['service_date']) ?>)</small><?php endif; ?></span>
                        <span><?= e(format_kes($ln['subtotal'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endforeach; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
