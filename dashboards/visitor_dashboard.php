<?php
// dashboards/visitor_dashboard.php
// Visitor dashboard: KPIs, bookings, receipts, Pay Now, cancel pending, star reviews.
// Owner: Patience Njoki (Member 5) | Branch: feat/visitor-provider-dashboards

// Load the PDO connection ($pdo) and BASE_URL first, then the auth helpers (same order as header.php).
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/auth_guard.php';

// RBAC: only logged-in users with the 'visitor' role may continue; everyone else is redirected.
requireRole(['visitor']);

// The logged-in visitor's id, cast to int so it is always a safe number.
$userId = (int) $_SESSION['user_id'];

// If your listings table names the title column differently (e.g. listing_name), change ONLY this line.
const LISTING_TITLE_COL = 'title';

// Store a one-time message in the session so it survives the redirect after a POST.
function dash_flash(string $type, string $msg): void
{
    $_SESSION['dash_flash'] = ['type' => $type, 'msg' => $msg];
}

// Redirect back to this page (Post/Redirect/Get) so refreshing never re-submits a form.
function redirect_self(): void
{
    header('Location: ' . BASE_URL . '/dashboards/visitor_dashboard.php');
    exit;
}

// ---------------------------------------------------------------------------
// POST handling: cancel a pending booking OR submit a review
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF: reject any POST that does not carry the token stored in this visitor's session.
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        dash_flash('danger', 'Security token invalid or expired. Please try again.');
        redirect_self();
    }

    $action = $_POST['action'] ?? '';

    // ---- Cancel a pending booking -------------------------------------------------
    if ($action === 'cancel_booking') {
        $bookingId = (int) ($_POST['booking_id'] ?? 0);

        // Ownership + status check inside the WHERE clause: only MY booking, only while still pending.
        $stmt = $pdo->prepare(
            "UPDATE bookings SET booking_status = 'cancelled'
             WHERE booking_id = :bid AND user_id = :uid AND booking_status = 'pending'"
        );
        $stmt->execute([':bid' => $bookingId, ':uid' => $userId]);

        // rowCount() is 0 when the booking was not mine or was no longer pending.
        if ($stmt->rowCount() === 1) {
            dash_flash('success', 'Booking cancelled.');
        } else {
            dash_flash('warning', 'Only your own pending bookings can be cancelled.');
        }
    }

    // ---- Submit a 1-5 star review -------------------------------------------------
    elseif ($action === 'submit_review') {
        $bookingId = (int) ($_POST['booking_id'] ?? 0);
        $listingId = (int) ($_POST['listing_id'] ?? 0);
        $rating    = (int) ($_POST['rating'] ?? 0);
        $comment   = trim($_POST['comment'] ?? '');

        // Server-side validation (client-side checks can be bypassed).
        if ($rating < 1 || $rating > 5) {
            dash_flash('danger', 'Please choose a rating from 1 to 5.');
            redirect_self();
        }

        // The service must be in MY booking, and that booking must be completed.
        $chk = $pdo->prepare(
            "SELECT 1 FROM bookings b
             JOIN booking_items bi ON bi.booking_id = b.booking_id
             WHERE b.booking_id = :bid AND b.user_id = :uid
               AND b.booking_status = 'completed' AND bi.listing_id = :lid"
        );
        $chk->execute([':bid' => $bookingId, ':uid' => $userId, ':lid' => $listingId]);
        if (!$chk->fetchColumn()) {
            dash_flash('danger', 'You can only review services from your completed bookings.');
            redirect_self();
        }

        // Duplicate guard: one review per booking + service + visitor.
        $dup = $pdo->prepare(
            "SELECT 1 FROM reviews WHERE booking_id = :bid AND listing_id = :lid AND user_id = :uid"
        );
        $dup->execute([':bid' => $bookingId, ':lid' => $listingId, ':uid' => $userId]);
        if ($dup->fetchColumn()) {
            dash_flash('warning', 'You have already reviewed this service.');
            redirect_self();
        }

        // Safe insert with bound parameters (no string concatenation).
        $ins = $pdo->prepare(
            "INSERT INTO reviews (booking_id, listing_id, user_id, rating, comment)
             VALUES (:bid, :lid, :uid, :rating, :comment)"
        );
        $ins->execute([
            ':bid' => $bookingId, ':lid' => $listingId, ':uid' => $userId,
            ':rating' => $rating, ':comment' => $comment,
        ]);
        dash_flash('success', 'Thank you! Your review has been saved.');
    }

    redirect_self();
}

// ---------------------------------------------------------------------------
// Data for display
// ---------------------------------------------------------------------------

// My bookings, newest first, plus the M-Pesa receipt code of the completed payment (if any).
$stmt = $pdo->prepare(
    "SELECT b.booking_id, b.booking_reference, b.booking_status, b.created_at,
            (SELECT p.transaction_code FROM payments p
              WHERE p.booking_id = b.booking_id AND p.payment_status = 'completed'
              ORDER BY p.payment_id DESC LIMIT 1) AS receipt_code
     FROM bookings b WHERE b.user_id = :uid ORDER BY b.booking_id DESC"
);
$stmt->execute([':uid' => $userId]);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// All line items of my bookings in ONE query (avoids a query per booking).
$stmt = $pdo->prepare(
    "SELECT bi.booking_id, bi.listing_id, bi.quantity, bi.unit_price, bi.subtotal, bi.service_date,
            l." . LISTING_TITLE_COL . " AS listing_title
     FROM booking_items bi
     JOIN bookings b ON b.booking_id = bi.booking_id
     JOIN listings l ON l.listing_id = bi.listing_id
     WHERE b.user_id = :uid"
);
$stmt->execute([':uid' => $userId]);
$itemsByBooking = [];
$totalsByBooking = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $it) {
    $itemsByBooking[$it['booking_id']][] = $it;                        // group items under their booking
    $totalsByBooking[$it['booking_id']] = ($totalsByBooking[$it['booking_id']] ?? 0) + $it['subtotal'];
}

// Which (booking, listing) pairs I already reviewed, for hiding the form.
$stmt = $pdo->prepare("SELECT booking_id, listing_id FROM reviews WHERE user_id = :uid");
$stmt->execute([':uid' => $userId]);
$reviewed = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $reviewed[$r['booking_id'] . '-' . $r['listing_id']] = true;
}

// KPI numbers computed from the data above.
$kpiTotal = count($bookings);
$kpiPending = $kpiCompleted = 0;
$kpiSpent = 0;
foreach ($bookings as $b) {
    if ($b['booking_status'] === 'pending')   { $kpiPending++; }
    if ($b['booking_status'] === 'completed') { $kpiCompleted++; }
    // Money counts as spent only once the booking is confirmed or completed.
    if (in_array($b['booking_status'], ['confirmed', 'completed'], true)) {
        $kpiSpent += $totalsByBooking[$b['booking_id']] ?? 0;
    }
}

// Pick a Bootstrap badge colour per status.
function status_badge(string $s): string
{
    return ['pending' => 'warning text-dark', 'confirmed' => 'primary',
            'completed' => 'success', 'cancelled' => 'secondary'][$s] ?? 'light text-dark';
}

// Read and clear the flash message.
$flash = $_SESSION['dash_flash'] ?? null;
unset($_SESSION['dash_flash']);

// Shared layout (header loads Bootstrap, navbar renders navigation).
$pageTitle = 'My Dashboard';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>
<div class="container my-4">
    <h1 class="h3 mb-3">My Dashboard</h1>

    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div>
    <?php endif; ?>

    <!-- KPI cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="card text-center"><div class="card-body">
            <div class="text-muted small">Total Bookings</div><div class="fs-3"><?= $kpiTotal ?></div></div></div></div>
        <div class="col-6 col-md-3"><div class="card text-center"><div class="card-body">
            <div class="text-muted small">Pending Payment</div><div class="fs-3"><?= $kpiPending ?></div></div></div></div>
        <div class="col-6 col-md-3"><div class="card text-center"><div class="card-body">
            <div class="text-muted small">Completed Trips</div><div class="fs-3"><?= $kpiCompleted ?></div></div></div></div>
        <div class="col-6 col-md-3"><div class="card text-center"><div class="card-body">
            <div class="text-muted small">Total Spent</div><div class="fs-3"><?= e(format_kes($kpiSpent)) ?></div></div></div></div>
    </div>

    <h2 class="h5">My Itineraries</h2>
    <?php if (!$bookings): ?>
        <div class="alert alert-info">No bookings yet. <a href="<?= BASE_URL ?>/index.php">Browse services</a>.</div>
    <?php endif; ?>

    <?php foreach ($bookings as $b): $bid = (int) $b['booking_id']; ?>
        <div class="card mb-3">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <strong><?= e($b['booking_reference']) ?></strong>
                    <span class="badge bg-<?= status_badge($b['booking_status']) ?> ms-2"><?= e(ucfirst($b['booking_status'])) ?></span>
                    <small class="text-muted ms-2"><?= e($b['created_at']) ?></small>
                </div>
                <div class="d-flex gap-2">
                    <?php if ($b['receipt_code']): ?>
                        <!-- Receipt link only when an M-Pesa payment was completed -->
                        <a class="btn btn-sm btn-outline-success"
                           href="<?= BASE_URL ?>/receipt.php?booking_id=<?= $bid ?>">Receipt (<?= e($b['receipt_code']) ?>)</a>
                    <?php endif; ?>
                    <?php if ($b['booking_status'] === 'pending'): ?>
                        <!-- Resume payment -->
                        <a class="btn btn-sm btn-warning"
                           href="<?= BASE_URL ?>/mpesa/mpesa_stk.php?booking_id=<?= $bid ?>">Pay Now</a>
                        <!-- Cancel (POST + CSRF; ownership re-checked on the server) -->
                        <form method="POST" onsubmit="return confirm('Cancel this booking?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="cancel_booking">
                            <input type="hidden" name="booking_id" value="<?= $bid ?>">
                            <button class="btn btn-sm btn-outline-danger">Cancel</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <ul class="list-group list-group-flush">
                <?php foreach ($itemsByBooking[$bid] ?? [] as $it): $lid = (int) $it['listing_id']; ?>
                    <li class="list-group-item">
                        <div class="d-flex justify-content-between">
                            <span><?= e($it['listing_title']) ?> &times; <?= (int) $it['quantity'] ?>
                                <?php if (!empty($it['service_date'])): ?>
                                    <small class="text-muted">(<?= e($it['service_date']) ?>)</small>
                                <?php endif; ?>
                            </span>
                            <span><?= e(format_kes($it['subtotal'])) ?></span>
                        </div>

                        <?php if ($b['booking_status'] === 'completed'): ?>
                            <?php if (isset($reviewed[$bid . '-' . $lid])): ?>
                                <small class="text-success">&#10003; Reviewed</small>
                            <?php else: ?>
                                <!-- Review form: shown only for completed bookings and not yet reviewed -->
                                <form method="POST" class="row g-2 mt-1">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="submit_review">
                                    <input type="hidden" name="booking_id" value="<?= $bid ?>">
                                    <input type="hidden" name="listing_id" value="<?= $lid ?>">
                                    <div class="col-auto">
                                        <select name="rating" class="form-select form-select-sm" required>
                                            <option value="">Rating</option>
                                            <?php for ($i = 5; $i >= 1; $i--): ?>
                                                <option value="<?= $i ?>"><?= str_repeat('★', $i) ?> (<?= $i ?>)</option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                    <div class="col">
                                        <input type="text" name="comment" maxlength="500"
                                               class="form-control form-control-sm" placeholder="Short comment (optional)">
                                    </div>
                                    <div class="col-auto"><button class="btn btn-sm btn-success">Submit Review</button></div>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="card-footer text-end"><strong>Total: <?= e(format_kes($totalsByBooking[$bid] ?? 0)) ?></strong></div>
        </div>
    <?php endforeach; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
