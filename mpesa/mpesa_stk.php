<?php
// Load database connection, session/role guard, and shared M-Pesa helpers.
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/mpesa_helpers.php';

// Restrict checkout and M-Pesa STK Push initiation to logged-in visitors.
requireRole(['visitor']);

$visitorId = (int) $_SESSION['user_id'];
$errorMessage = '';
$infoMessage = '';
$activeBooking = null;
$activePayment = null;
$activeMode = 'sandbox';

/**
 * Load a booking belonging to the logged-in visitor along with its latest payment record.
 */
function load_visitor_booking(PDO $pdo, int $bookingId, int $visitorId): ?array {
    $stmt = $pdo->prepare(
        'SELECT b.*
         FROM bookings b
         WHERE b.booking_id = :booking_id AND b.user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute([
        'booking_id' => $bookingId,
        'user_id'    => $visitorId,
    ]);
    $booking = $stmt->fetch();
    if (!$booking) {
        return null;
    }

    $payStmt = $pdo->prepare(
        'SELECT * FROM payments WHERE booking_id = :booking_id ORDER BY payment_id DESC LIMIT 1'
    );
    $payStmt->execute(['booking_id' => $bookingId]);
    $booking['latest_payment'] = $payStmt->fetch() ?: null;

    return $booking;
}

// Handle POST workflows: (1) create booking from cart, (2) pay existing pending booking, (3) confirm/fail sandbox PIN.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid security token. Please return to checkout and try again.';
    } else {
        $intent = trim((string) ($_POST['intent'] ?? 'checkout_cart'));

        if ($intent === 'checkout_cart') {
            $phone = normalize_kenyan_phone((string) ($_POST['phone_number'] ?? ''));
            $activeMode = (($_POST['payment_mode'] ?? 'sandbox') === 'daraja') ? 'daraja' : 'sandbox';
            $cart = $_SESSION['cart'] ?? [];

            if (!$phone) {
                $errorMessage = 'Please enter a valid Kenyan M-Pesa phone number (e.g., 0712345678 or 254712345678).';
            } elseif (!is_array($cart) || count($cart) === 0) {
                $_SESSION['cart_flash_error'] = 'Your cart is empty. Add a service before checking out.';
                header('Location: ' . BASE_URL . '/cart_checkout.php');
                exit();
            } else {
                $cartIds = array_values(array_filter(array_map('intval', array_keys($cart)), fn($id) => $id > 0));
                $placeholders = implode(',', array_fill(0, count($cartIds), '?'));

                try {
                    $pdo->beginTransaction();

                    // Re-query authoritative prices and availability inside the transaction.
                    $listStmt = $pdo->prepare(
                        "SELECT listing_id, provider_id, title, price
                         FROM listings
                         WHERE listing_id IN ($placeholders)
                           AND availability_status = 'available'"
                    );
                    $listStmt->execute($cartIds);
                    $dbListings = $listStmt->fetchAll();

                    $listingMap = [];
                    foreach ($dbListings as $row) {
                        $listingMap[(int) $row['listing_id']] = $row;
                    }

                    $orderItems = [];
                    $totalAmount = 0.00;
                    foreach ($cartIds as $id) {
                        if (!isset($listingMap[$id])) {
                            continue;
                        }
                        $qty = max(1, min(50, (int) ($cart[$id]['quantity'] ?? 1)));
                        $unitPrice = (float) $listingMap[$id]['price'];
                        $subtotal = round($unitPrice * $qty, 2);
                        $totalAmount = round($totalAmount + $subtotal, 2);

                        $orderItems[] = [
                            'listing_id'   => $id,
                            'quantity'     => $qty,
                            'unit_price'   => $unitPrice,
                            'subtotal'     => $subtotal,
                            'service_date' => $cart[$id]['service_date'] ?? null,
                        ];
                    }

                    if (count($orderItems) === 0 || $totalAmount <= 0) {
                        throw new RuntimeException('Selected services are no longer available.');
                    }

                    // Generate a unique booking reference (e.g., KUTUS-A1B2C3D4).
                    $bookingReference = 'KUTUS-' . strtoupper(bin2hex(random_bytes(4)));

                    // Insert parent booking record.
                    $insertBooking = $pdo->prepare(
                        "INSERT INTO bookings (user_id, booking_reference, booking_status, total_amount)
                         VALUES (:user_id, :booking_reference, 'pending', :total_amount)"
                    );
                    $insertBooking->execute([
                        'user_id'           => $visitorId,
                        'booking_reference' => $bookingReference,
                        'total_amount'      => $totalAmount,
                    ]);
                    $bookingId = (int) $pdo->lastInsertId();

                    // Insert each booking line item.
                    $insertItem = $pdo->prepare(
                        'INSERT INTO booking_items (booking_id, listing_id, quantity, unit_price, subtotal, service_date)
                         VALUES (:booking_id, :listing_id, :quantity, :unit_price, :subtotal, :service_date)'
                    );
                    foreach ($orderItems as $item) {
                        $insertItem->execute([
                            'booking_id'   => $bookingId,
                            'listing_id'   => $item['listing_id'],
                            'quantity'     => $item['quantity'],
                            'unit_price'   => $item['unit_price'],
                            'subtotal'     => $item['subtotal'],
                            'service_date' => $item['service_date'],
                        ]);
                    }

                    // Create a pending M-Pesa payment record with a temporary simulated CheckoutRequestID.
                    $simCheckoutId = 'ws_CO_SIM_' . strtoupper(bin2hex(random_bytes(6)));
                    $insertPayment = $pdo->prepare(
                        "INSERT INTO payments (booking_id, payment_method, amount, payment_status, phone_number, checkout_request_id)
                         VALUES (:booking_id, 'mpesa', :amount, 'pending', :phone_number, :checkout_request_id)"
                    );
                    $insertPayment->execute([
                        'booking_id'          => $bookingId,
                        'amount'              => $totalAmount,
                        'phone_number'        => $phone,
                        'checkout_request_id' => $simCheckoutId,
                    ]);
                    $paymentId = (int) $pdo->lastInsertId();

                    $pdo->commit();
                    $_SESSION['cart'] = [];

                    // Trigger Live Daraja STK Push if selected by the visitor.
                    if ($activeMode === 'daraja') {
                        $stkResult = initiate_daraja_stk_push($phone, $totalAmount, $bookingReference, 'KutusConnect');
                        if ($stkResult['ok'] && !empty($stkResult['checkout_request_id'])) {
                            $updCheckout = $pdo->prepare(
                                'UPDATE payments SET checkout_request_id = :crid WHERE payment_id = :pid'
                            );
                            $updCheckout->execute([
                                'crid' => $stkResult['checkout_request_id'],
                                'pid'  => $paymentId,
                            ]);
                            $infoMessage = $stkResult['customer_message'];
                        } else {
                            $errorMessage = $stkResult['error'] ?? 'Could not initiate Live Daraja STK Push.';
                            $activeMode = 'sandbox';
                        }
                    }

                    $activeBooking = load_visitor_booking($pdo, $bookingId, $visitorId);
                    $activePayment = $activeBooking['latest_payment'] ?? null;
                } catch (Throwable $ex) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Checkout creation failed: ' . $ex->getMessage());
                    $errorMessage = $ex instanceof RuntimeException
                        ? $ex->getMessage()
                        : 'Could not create your booking right now. Please try again.';
                }
            }
        } elseif ($intent === 'pay_existing') {
            $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
            $phone = normalize_kenyan_phone((string) ($_POST['phone_number'] ?? ''));
            $activeMode = (($_POST['payment_mode'] ?? 'sandbox') === 'daraja') ? 'daraja' : 'sandbox';

            $activeBooking = $bookingId ? load_visitor_booking($pdo, $bookingId, $visitorId) : null;
            $activePayment = $activeBooking['latest_payment'] ?? null;
            if (!$activeBooking) {
                $errorMessage = 'Booking not found or access denied.';
            } elseif ($activeBooking['booking_status'] !== 'pending') {
                header('Location: ' . BASE_URL . '/receipt.php?booking_id=' . $bookingId);
                exit();
            } elseif (!$phone) {
                $errorMessage = 'Please enter a valid Kenyan M-Pesa phone number.';
            } else {
                // Reuse pending payment or insert a fresh pending attempt for this booking.
                $simCheckoutId = 'ws_CO_SIM_' . strtoupper(bin2hex(random_bytes(6)));
                $insertPay = $pdo->prepare(
                    "INSERT INTO payments (booking_id, payment_method, amount, payment_status, phone_number, checkout_request_id)
                     VALUES (:booking_id, 'mpesa', :amount, 'pending', :phone_number, :checkout_request_id)"
                );
                $insertPay->execute([
                    'booking_id'          => $bookingId,
                    'amount'              => (float) $activeBooking['total_amount'],
                    'phone_number'        => $phone,
                    'checkout_request_id' => $simCheckoutId,
                ]);
                $paymentId = (int) $pdo->lastInsertId();

                if ($activeMode === 'daraja') {
                    $stkResult = initiate_daraja_stk_push(
                        $phone,
                        (float) $activeBooking['total_amount'],
                        $activeBooking['booking_reference'],
                        'KutusConnect'
                    );
                    if ($stkResult['ok'] && !empty($stkResult['checkout_request_id'])) {
                        $upd = $pdo->prepare('UPDATE payments SET checkout_request_id = :crid WHERE payment_id = :pid');
                        $upd->execute(['crid' => $stkResult['checkout_request_id'], 'pid' => $paymentId]);
                        $infoMessage = $stkResult['customer_message'];
                    } else {
                        $errorMessage = $stkResult['error'] ?? 'Live Daraja request failed.';
                        $activeMode = 'sandbox';
                    }
                }

                $activeBooking = load_visitor_booking($pdo, $bookingId, $visitorId);
                $activePayment = $activeBooking['latest_payment'] ?? null;
            }
        } elseif ($intent === 'simulate_pin') {
            $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
            $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);
            $simResult = trim((string) ($_POST['sim_action'] ?? 'confirm'));
            $demoPin = trim((string) ($_POST['mpesa_pin'] ?? ''));

            $activeBooking = $bookingId ? load_visitor_booking($pdo, $bookingId, $visitorId) : null;
            if (!$activeBooking || !$paymentId) {
                $errorMessage = 'Invalid payment session. Please retry from your dashboard.';
            } else {
                // Verify the payment belongs to this booking.
                $payCheck = $pdo->prepare(
                    'SELECT * FROM payments WHERE payment_id = :pid AND booking_id = :bid LIMIT 1'
                );
                $payCheck->execute(['pid' => $paymentId, 'bid' => $bookingId]);
                $activePayment = $payCheck->fetch();

                if (!$activePayment) {
                    $errorMessage = 'Matching payment record was not found.';
                } elseif ($activePayment['payment_status'] === 'completed') {
                    header('Location: ' . BASE_URL . '/receipt.php?booking_id=' . $bookingId);
                    exit();
                } elseif ($simResult === 'fail') {
                    $failStmt = $pdo->prepare(
                        "UPDATE payments SET payment_status = 'failed' WHERE payment_id = :pid AND payment_status = 'pending'"
                    );
                    $failStmt->execute(['pid' => $paymentId]);
                    $errorMessage = 'Payment simulation cancelled/failed. Your booking remains pending so you can retry.';
                    $activeBooking = load_visitor_booking($pdo, $bookingId, $visitorId);
                    $activePayment = $activeBooking['latest_payment'] ?? null;
                } elseif (!preg_match('/^\d{4}$/', $demoPin)) {
                    $errorMessage = 'Please enter any 4-digit sandbox PIN (e.g., 1234) to confirm payment.';
                } else {
                    $txCode = 'QKT' . strtoupper(bin2hex(random_bytes(4)));
                    complete_booking_payment($pdo, $bookingId, $paymentId, $txCode);
                    header('Location: ' . BASE_URL . '/receipt.php?booking_id=' . $bookingId);
                    exit();
                }
            }
        }
    }
} elseif (isset($_GET['booking_id'])) {
    // Allow visitors returning via "Pay Now" on visitor_dashboard.php or polling Live Daraja status.
    $bookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
    $activeBooking = $bookingId ? load_visitor_booking($pdo, $bookingId, $visitorId) : null;

    if ($activeBooking) {
        $activePayment = $activeBooking['latest_payment'] ?? null;
        if ($activeBooking['booking_status'] !== 'pending' || ($activePayment && $activePayment['payment_status'] === 'completed')) {
            header('Location: ' . BASE_URL . '/receipt.php?booking_id=' . $bookingId);
            exit();
        }
        // Preserve Live Daraja mode when polling a real CheckoutRequestID.
        $checkoutId = (string) ($activePayment['checkout_request_id'] ?? '');
        if ($checkoutId !== '' && strpos($checkoutId, 'ws_CO_SIM_') !== 0) {
            $activeMode = 'daraja';
        }
    } else {
        $errorMessage = 'Pending booking not found.';
    }
}

$pageTitle = 'M-Pesa STK Payment';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card service-card shadow-sm p-4">
                <h1 class="section-title text-center mb-2">M-Pesa Express (STK Push)</h1>
                <p class="text-muted text-center mb-4">KutusConnect Secure Payment Gateway</p>

                <?php if ($infoMessage !== ''): ?>
                    <div class="alert alert-info" role="alert"><?= e($infoMessage) ?></div>
                <?php endif; ?>

                <?php if ($errorMessage !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= e($errorMessage) ?></div>
                <?php endif; ?>

                <?php if (!$activeBooking): ?>
                    <div class="text-center py-3">
                        <p class="mb-3">No active checkout booking selected.</p>
                        <a href="<?= e(BASE_URL) ?>/cart_checkout.php" class="btn btn-warning">Back to Cart</a>
                        <a href="<?= e(BASE_URL) ?>/dashboards/visitor_dashboard.php" class="btn btn-outline-success ms-2">My Bookings</a>
                    </div>
                <?php elseif ($activePayment && $activePayment['payment_status'] === 'pending' && $activeMode === 'daraja'): ?>
                    <!-- Live Daraja polling screen -->
                    <div class="border rounded p-3 bg-light mb-4">
                        <p class="mb-1"><strong>Booking Reference:</strong> <?= e($activeBooking['booking_reference']) ?></p>
                        <p class="mb-1"><strong>Amount:</strong> <?= e(format_kes($activeBooking['total_amount'])) ?></p>
                        <p class="mb-1"><strong>Phone:</strong> <?= e($activePayment['phone_number'] ?? 'N/A') ?></p>
                        <p class="mb-0"><strong>CheckoutRequestID:</strong> <code><?= e($activePayment['checkout_request_id'] ?? '') ?></code></p>
                    </div>

                    <p class="small text-muted">
                        Check your phone for the Safaricom M-Pesa PIN prompt. Once you enter your PIN, click below to check confirmation.
                    </p>

                    <div class="d-grid gap-2">
                        <a href="<?= e(BASE_URL) ?>/mpesa/mpesa_stk.php?booking_id=<?= (int) $activeBooking['booking_id'] ?>" class="btn btn-warning">
                            Refresh Payment Status
                        </a>
                        <a href="<?= e(BASE_URL) ?>/dashboards/visitor_dashboard.php" class="btn btn-outline-secondary">
                            Back to Visitor Dashboard
                        </a>
                    </div>
                <?php elseif ($activePayment && $activePayment['payment_status'] === 'pending'): ?>
                    <!-- Sandbox Simulation: simulated phone STK Push prompt -->
                    <div class="border rounded p-3 bg-light mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge bg-success">M-PESA SANDBOX PROMPT</span>
                            <span class="small text-muted"><?= e($activeBooking['booking_reference']) ?></span>
                        </div>
                        <p class="mb-1">
                            Pay <strong>KutusConnect</strong> <?= e(format_kes($activeBooking['total_amount'])) ?>
                            from <strong><?= e($activePayment['phone_number'] ?? '2547XXXXXXXX') ?></strong>.
                        </p>
                        <p class="small text-muted mb-0">
                            Enter any 4-digit sandbox PIN (e.g., <code>1234</code>) to simulate customer PIN approval.
                        </p>
                    </div>

                    <form action="<?= e(BASE_URL) ?>/mpesa/mpesa_stk.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="intent" value="simulate_pin">
                        <input type="hidden" name="booking_id" value="<?= (int) $activeBooking['booking_id'] ?>">
                        <input type="hidden" name="payment_id" value="<?= (int) $activePayment['payment_id'] ?>">

                        <div class="mb-3">
                            <label for="mpesa_pin" class="form-label fw-semibold">M-Pesa PIN (Sandbox)</label>
                            <input
                                type="password"
                                id="mpesa_pin"
                                name="mpesa_pin"
                                class="form-control text-center fs-5"
                                maxlength="4"
                                inputmode="numeric"
                                placeholder="1234"
                                value="1234"
                            >
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" name="sim_action" value="confirm" class="btn btn-warning py-2">
                                Confirm Payment (<?= e(format_kes($activeBooking['total_amount'])) ?>)
                            </button>
                            <button type="submit" name="sim_action" value="fail" class="btn btn-outline-danger">
                                Cancel / Simulate Failed Payment
                            </button>
                        </div>
                    </form>
                <?php else: ?>
                    <!-- Retry form for an existing pending booking whose last payment failed or hasn't started -->
                    <div class="border rounded p-3 bg-light mb-4">
                        <p class="mb-1"><strong>Booking Reference:</strong> <?= e($activeBooking['booking_reference']) ?></p>
                        <p class="mb-0"><strong>Amount Due:</strong> <?= e(format_kes($activeBooking['total_amount'])) ?></p>
                    </div>

                    <form action="<?= e(BASE_URL) ?>/mpesa/mpesa_stk.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="intent" value="pay_existing">
                        <input type="hidden" name="booking_id" value="<?= (int) $activeBooking['booking_id'] ?>">

                        <div class="mb-3">
                            <label for="retry_phone" class="form-label fw-semibold">M-Pesa Phone Number</label>
                            <input
                                type="tel"
                                id="retry_phone"
                                name="phone_number"
                                class="form-control"
                                placeholder="0712345678 or 254712345678"
                                value="<?= e($activePayment['phone_number'] ?? '') ?>"
                                required
                            >
                        </div>

                        <div class="mb-4">
                            <label for="retry_mode" class="form-label fw-semibold">M-Pesa Gateway Mode</label>
                            <select id="retry_mode" name="payment_mode" class="form-select">
                                <option value="sandbox" selected>Sandbox Simulation (Local Demo)</option>
                                <option value="daraja">Live Safaricom Daraja STK Push</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-warning w-100 py-2">
                            Send M-Pesa Prompt
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
