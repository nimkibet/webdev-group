<?php
// Load database connection (defines BASE_URL) and session/security helpers.
require_once __DIR__ . '/config/db_connect.php';
require_once __DIR__ . '/includes/auth_guard.php';

// Ensure the session itinerary cart array always exists.
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

/**
 * Validate an optional YYYY-MM-DD service date and return it or null.
 */
function parse_optional_service_date(?string $rawDate): ?string {
    $date = trim((string) ($rawDate ?? ''));
    if ($date === '') {
        return null;
    }
    $parsed = DateTime::createFromFormat('Y-m-d', $date);
    return ($parsed && $parsed->format('Y-m-d') === $date) ? $date : null;
}

// Process cart mutations (add, update, remove, clear) with CSRF protection and PRG redirect.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $_SESSION['cart_flash_error'] = 'Invalid security token. Please try your cart action again.';
        header('Location: ' . BASE_URL . '/cart_checkout.php');
        exit();
    }

    $action = trim((string) ($_POST['action'] ?? ''));
    $listingId = filter_input(INPUT_POST, 'listing_id', FILTER_VALIDATE_INT);

    if ($action === 'add') {
        $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
        $quantity = ($quantity && $quantity > 0) ? min($quantity, 50) : 1;
        $serviceDate = parse_optional_service_date($_POST['service_date'] ?? null);

        if (!$listingId || $listingId < 1) {
            $_SESSION['cart_flash_error'] = 'Invalid service selected.';
        } else {
            // Confirm the service exists and is available in MySQL before adding to cart.
            $checkStmt = $pdo->prepare(
                "SELECT listing_id, title
                 FROM listings
                 WHERE listing_id = :listing_id AND availability_status = 'available'
                 LIMIT 1"
            );
            $checkStmt->execute(['listing_id' => $listingId]);
            $listingRow = $checkStmt->fetch();

            if (!$listingRow) {
                $_SESSION['cart_flash_error'] = 'This service is currently unavailable.';
            } else {
                $existingQty = isset($_SESSION['cart'][$listingId]['quantity'])
                    ? (int) $_SESSION['cart'][$listingId]['quantity']
                    : 0;
                $existingDate = $_SESSION['cart'][$listingId]['service_date'] ?? null;

                $_SESSION['cart'][$listingId] = [
                    'listing_id'   => $listingId,
                    'quantity'     => min(50, $existingQty + $quantity),
                    'service_date' => $serviceDate ?? $existingDate,
                ];
                $_SESSION['cart_flash_success'] = '"' . $listingRow['title'] . '" was added to your itinerary cart.';
            }
        }
    } elseif ($action === 'update') {
        $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
        $serviceDate = parse_optional_service_date($_POST['service_date'] ?? null);

        if ($listingId && isset($_SESSION['cart'][$listingId])) {
            if ($quantity === false || $quantity === null || $quantity <= 0) {
                unset($_SESSION['cart'][$listingId]);
                $_SESSION['cart_flash_success'] = 'Item removed from your itinerary cart.';
            } else {
                $_SESSION['cart'][$listingId]['quantity'] = min(50, (int) $quantity);
                $_SESSION['cart'][$listingId]['service_date'] = $serviceDate;
                $_SESSION['cart_flash_success'] = 'Cart item updated.';
            }
        }
    } elseif ($action === 'remove') {
        if ($listingId && isset($_SESSION['cart'][$listingId])) {
            unset($_SESSION['cart'][$listingId]);
            $_SESSION['cart_flash_success'] = 'Item removed from your itinerary cart.';
        }
    } elseif ($action === 'clear') {
        $_SESSION['cart'] = [];
        $_SESSION['cart_flash_success'] = 'Your itinerary cart has been cleared.';
    } else {
        $_SESSION['cart_flash_error'] = 'Unsupported cart action.';
    }

    header('Location: ' . BASE_URL . '/cart_checkout.php');
    exit();
}

// Consume one-time flash messages before rendering the page.
$flashSuccess = $_SESSION['cart_flash_success'] ?? '';
$flashError = $_SESSION['cart_flash_error'] ?? '';
unset($_SESSION['cart_flash_success'], $_SESSION['cart_flash_error']);

// Hydrate cart items from MySQL so displayed prices are always authoritative.
$cartItems = [];
$cartTotal = 0.00;
$cartIds = array_values(array_filter(array_map('intval', array_keys($_SESSION['cart'])), fn($id) => $id > 0));

if (count($cartIds) > 0) {
    $placeholders = implode(',', array_fill(0, count($cartIds), '?'));
    $sql = "
        SELECT
            l.listing_id,
            l.provider_id,
            l.title,
            l.category,
            l.price,
            l.location,
            l.image_path,
            p.business_name,
            p.verification_status
        FROM listings l
        JOIN providers p ON l.provider_id = p.provider_id
        WHERE l.listing_id IN ($placeholders)
          AND l.availability_status = 'available'
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($cartIds);
    $rows = $stmt->fetchAll();

    // Map fetched rows by listing_id to rebuild the cart and drop unavailable items.
    $availableMap = [];
    foreach ($rows as $row) {
        $availableMap[(int) $row['listing_id']] = $row;
    }

    $droppedUnavailable = false;
    foreach ($cartIds as $id) {
        if (!isset($availableMap[$id])) {
            unset($_SESSION['cart'][$id]);
            $droppedUnavailable = true;
            continue;
        }

        $listing = $availableMap[$id];
        $qty = max(1, (int) ($_SESSION['cart'][$id]['quantity'] ?? 1));
        $unitPrice = (float) $listing['price'];
        $subtotal = round($unitPrice * $qty, 2);
        $cartTotal = round($cartTotal + $subtotal, 2);

        $cartItems[] = [
            'listing_id'          => $id,
            'title'               => $listing['title'],
            'category'            => $listing['category'],
            'location'            => $listing['location'],
            'image_path'          => $listing['image_path'] ?: 'assets/images/experiences.svg',
            'business_name'       => $listing['business_name'],
            'verification_status' => $listing['verification_status'],
            'unit_price'          => $unitPrice,
            'quantity'            => $qty,
            'service_date'        => $_SESSION['cart'][$id]['service_date'] ?? null,
            'subtotal'            => $subtotal,
        ];
    }

    if ($droppedUnavailable && $flashError === '') {
        $flashError = 'One or more services in your cart are no longer available and were removed.';
    }
}

$pageTitle = 'Itinerary Cart & Checkout';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h1 class="section-title mb-1">Your Itinerary Cart</h1>
            <p class="text-muted mb-0">Review your selected Kutus services and complete booking via M-Pesa.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>/index.php#services" class="btn btn-outline-success mt-2 mt-sm-0">
            Continue Browsing
        </a>
    </div>

    <?php if ($flashSuccess !== ''): ?>
        <div class="alert alert-success" role="alert"><?= e($flashSuccess) ?></div>
    <?php endif; ?>

    <?php if ($flashError !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= e($flashError) ?></div>
    <?php endif; ?>

    <?php if (count($cartItems) === 0): ?>
        <div class="card service-card shadow-sm p-5 text-center">
            <h4 class="mb-2">Your itinerary cart is empty</h4>
            <p class="text-muted mb-4">Browse accommodation, food, transport, and experiences around Kutus to build your trip.</p>
            <div>
                <a href="<?= e(BASE_URL) ?>/index.php#services" class="btn btn-warning px-4">Explore Services</a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <!-- Left column: Cart line items with update/remove controls -->
            <div class="col-lg-8">
                <?php foreach ($cartItems as $item): ?>
                    <div class="card service-card shadow-sm mb-3">
                        <div class="card-body">
                            <div class="row g-3 align-items-center">
                                <div class="col-sm-3 text-center">
                                    <img
                                        src="<?= e(BASE_URL . '/' . ltrim($item['image_path'], '/')) ?>"
                                        alt="<?= e($item['category']) ?>"
                                        class="img-fluid"
                                        style="max-height: 110px; object-fit: contain;"
                                    >
                                </div>
                                <div class="col-sm-9">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <div>
                                            <h5 class="mb-1">
                                                <a href="<?= e(BASE_URL) ?>/service_details.php?id=<?= (int) $item['listing_id'] ?>" class="text-decoration-none text-dark">
                                                    <?= e($item['title']) ?>
                                                </a>
                                            </h5>
                                            <p class="small text-muted mb-1">
                                                <?= e($item['business_name']) ?>
                                                <?php if ($item['verification_status'] === 'verified'): ?>
                                                    <span class="badge bg-success ms-1">Verified</span>
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                        <span class="fw-bold text-success"><?= e(format_kes($item['subtotal'])) ?></span>
                                    </div>

                                    <p class="small mb-3">
                                        Unit price: <strong><?= e(format_kes($item['unit_price'])) ?></strong>
                                        &bull; Category: <?= e(ucfirst($item['category'])) ?>
                                    </p>

                                    <div class="d-flex flex-wrap gap-2 align-items-end">
                                        <!-- Update quantity and optional service date -->
                                        <form action="<?= e(BASE_URL) ?>/cart_checkout.php" method="POST" class="d-flex flex-wrap gap-2 align-items-end">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="update">
                                            <input type="hidden" name="listing_id" value="<?= (int) $item['listing_id'] ?>">

                                            <div>
                                                <label class="form-label small mb-1" for="qty_<?= (int) $item['listing_id'] ?>">Qty</label>
                                                <input
                                                    type="number"
                                                    id="qty_<?= (int) $item['listing_id'] ?>"
                                                    name="quantity"
                                                    value="<?= (int) $item['quantity'] ?>"
                                                    min="1"
                                                    max="50"
                                                    class="form-control form-control-sm"
                                                    style="width: 80px;"
                                                >
                                            </div>

                                            <div>
                                                <label class="form-label small mb-1" for="date_<?= (int) $item['listing_id'] ?>">Service Date</label>
                                                <input
                                                    type="date"
                                                    id="date_<?= (int) $item['listing_id'] ?>"
                                                    name="service_date"
                                                    value="<?= e($item['service_date'] ?? '') ?>"
                                                    min="<?= date('Y-m-d') ?>"
                                                    class="form-control form-control-sm"
                                                >
                                            </div>

                                            <button type="submit" class="btn btn-outline-success btn-sm">Update</button>
                                        </form>

                                        <!-- Remove single item -->
                                        <form action="<?= e(BASE_URL) ?>/cart_checkout.php" method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="remove">
                                            <input type="hidden" name="listing_id" value="<?= (int) $item['listing_id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm">Remove</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- Clear entire cart -->
                <form action="<?= e(BASE_URL) ?>/cart_checkout.php" method="POST" class="mt-3">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="clear">
                    <button type="submit" class="btn btn-outline-secondary btn-sm">Clear Entire Cart</button>
                </form>
            </div>

            <!-- Right column: Order summary & M-Pesa checkout -->
            <div class="col-lg-4">
                <div class="card service-card shadow-sm p-4">
                    <h4 class="section-title mb-3">Checkout Summary</h4>

                    <div class="d-flex justify-content-between mb-2">
                        <span>Items in cart</span>
                        <strong><?= count($cartItems) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between border-top pt-2 mb-4">
                        <span class="fs-5 fw-bold">Total</span>
                        <span class="fs-5 fw-bold text-success"><?= e(format_kes($cartTotal)) ?></span>
                    </div>

                    <?php if (!isset($_SESSION['user_id'])): ?>
                        <div class="alert alert-warning mb-3">
                            Please sign in as a Visitor to place your booking and pay via M-Pesa.
                        </div>
                        <a href="<?= e(BASE_URL) ?>/login.php" class="btn btn-warning w-100 mb-2">Sign In to Checkout</a>
                        <a href="<?= e(BASE_URL) ?>/register.php" class="btn btn-outline-success w-100">Create Visitor Account</a>
                    <?php elseif (($_SESSION['role'] ?? '') !== 'visitor'): ?>
                        <div class="alert alert-info mb-0">
                            Only <strong>Visitor</strong> accounts can place bookings. Please sign in with a Visitor account to proceed to M-Pesa checkout.
                        </div>
                    <?php else: ?>
                        <form action="<?= e(BASE_URL) ?>/mpesa/mpesa_stk.php" method="POST">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="intent" value="checkout_cart">

                            <div class="mb-3">
                                <label for="phone_number" class="form-label fw-semibold">M-Pesa Phone Number</label>
                                <input
                                    type="tel"
                                    id="phone_number"
                                    name="phone_number"
                                    class="form-control"
                                    placeholder="0712345678 or 254712345678"
                                    pattern="^(?:254|0)[17]\d{8}$"
                                    required
                                >
                                <div class="form-text">Safaricom number that will receive the M-Pesa STK prompt.</div>
                            </div>

                            <div class="mb-4">
                                <label for="payment_mode" class="form-label fw-semibold">M-Pesa Gateway Mode</label>
                                <select id="payment_mode" name="payment_mode" class="form-select">
                                    <option value="sandbox" selected>Sandbox Simulation (Local Demo)</option>
                                    <option value="daraja">Live Safaricom Daraja STK Push</option>
                                </select>
                            </div>

                            <button type="submit" class="btn btn-warning w-100 py-2">
                                Pay <?= e(format_kes($cartTotal)) ?> via M-Pesa
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
