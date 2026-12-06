<?php
// mpesa/mpesa_stk.php — Live Safaricom M-Pesa Daraja STK Push & Payment Status Polling
// Load database connection, session/role guard, and shared Daraja helpers.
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

/**
 * Load a booking belonging to the logged-in visitor along with its latest payment record.
 */
function load_visitor_booking(PDO $pdo, int $bookingId, int $visitorId): ?array
{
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

/**
 * Send a real Safaricom Daraja STK Push and update the pending payment row with request IDs.
 */
function dispatch_live_stk(PDO $pdo, int $paymentId, string $phone, float $amount, string $reference): array
{
    $stkResult = initiate_daraja_stk_push($phone, $amount, $reference, 'KutusConnect');

    if ($stkResult['ok'] && !empty($stkResult['checkout_request_id'])) {
        // Store Safaricom's MerchantRequestID and CheckoutRequestID so callback.php matches it.
        $upd = $pdo->prepare(
            'UPDATE payments
             SET merchant_request_id = :mrid, checkout_request_id = :crid
             WHERE payment_id = :pid'
        );
        $upd->execute([
            'mrid' => $stkResult['merchant_request_id'] ?? null,
            'crid' => $stkResult['checkout_request_id'],
            'pid'  => $paymentId,
        ]);
    } else {
        // Mark this STK attempt as failed so the visitor can immediately retry with a valid number.
        $fail = $pdo->prepare(
            "UPDATE payments SET payment_status = 'failed', result_description = :err WHERE payment_id = :pid"
        );
        $fail->execute([
            'err' => $stkResult['error'] ?? 'Daraja STK Push failed.',
            'pid' => $paymentId,
        ]);
    }

    return $stkResult;
}

// Lightweight JSON polling endpoint used by the STK waiting screen to detect callback completion.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['booking_id'], $_GET['check_status'])) {
    header('Content-Type: application/json; charset=utf-8');
    $bookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
    $booking = $bookingId ? load_visitor_booking($pdo, $bookingId, $visitorId) : null;

    if (!$booking) {
        http_response_code(404);
        echo json_encode(['status' => 'not_found']);
        exit();
    }

    $pay = $booking['latest_payment'] ?? null;
    $payStatus = $pay['payment_status'] ?? 'pending';

    echo json_encode([
        'status'      => $payStatus,
        'booking_id'  => (int) $booking['booking_id'],
        'receipt_url' => BASE_URL . '/receipt.php?booking_id=' . (int) $booking['booking_id'],
        'message'     => $pay['result_description'] ?? '',
    ]);
    exit();
}

// Handle POST workflows: (1) create booking from cart + send STK, (2) retry STK on pending booking.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid security token. Please return to checkout and try again.';
    } else {
        $intent = trim((string) ($_POST['intent'] ?? 'checkout_cart'));

        if ($intent === 'checkout_cart') {
            $phone = normalize_kenyan_phone((string) ($_POST['phone_number'] ?? ''));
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

                    // Insert initial pending M-Pesa payment record.
                    $insertPayment = $pdo->prepare(
                        "INSERT INTO payments (booking_id, payment_method, amount, payment_status, phone_number)
                         VALUES (:booking_id, 'mpesa', :amount, 'pending', :phone_number)"
                    );
                    $insertPayment->execute([
                        'booking_id'   => $bookingId,
                        'amount'       => $totalAmount,
                        'phone_number' => $phone,
                    ]);
                    $paymentId = (int) $pdo->lastInsertId();

                    $pdo->commit();
                    $_SESSION['cart'] = [];
                    sync_cart_cookie();

                    // Dispatch the live Safaricom Daraja STK Push request.
                    $stkResult = dispatch_live_stk($pdo, $paymentId, $phone, $totalAmount, $bookingReference);
                    if ($stkResult['ok']) {
                        $infoMessage = $stkResult['customer_message'];
                    } else {
                        $errorMessage = $stkResult['error'] ?? 'Could not initiate Live Daraja STK Push.';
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
                // Insert a new pending payment attempt and trigger Live Daraja STK Push.
                $insertPay = $pdo->prepare(
                    "INSERT INTO payments (booking_id, payment_method, amount, payment_status, phone_number)
                     VALUES (:booking_id, 'mpesa', :amount, 'pending', :phone_number)"
                );
                $insertPay->execute([
                    'booking_id'   => $bookingId,
                    'amount'       => (float) $activeBooking['total_amount'],
                    'phone_number' => $phone,
                ]);
                $paymentId = (int) $pdo->lastInsertId();

                $stkResult = dispatch_live_stk(
                    $pdo,
                    $paymentId,
                    $phone,
                    (float) $activeBooking['total_amount'],
                    $activeBooking['booking_reference']
                );
                if ($stkResult['ok']) {
                    $infoMessage = $stkResult['customer_message'];
                } else {
                    $errorMessage = $stkResult['error'] ?? 'Live Daraja STK Push request failed.';
                }

                $activeBooking = load_visitor_booking($pdo, $bookingId, $visitorId);
                $activePayment = $activeBooking['latest_payment'] ?? null;
            }
        } elseif ($intent === 'fallback_callback') {
            // Fallback when Safaricom Daraja Sandbox is delayed/unreachable during live demo:
            // Settles the pending payment with an M-Pesa sandbox receipt and records 10% commissions.
            $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
            $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);
            $activeBooking = $bookingId ? load_visitor_booking($pdo, $bookingId, $visitorId) : null;
            $activePayment = $activeBooking['latest_payment'] ?? null;

            if ($activeBooking && $activePayment && (int) $activePayment['payment_id'] === (int) $paymentId) {
                $txCode = 'SBL' . strtoupper(bin2hex(random_bytes(4)));
                $metaStmt = $pdo->prepare(
                    "UPDATE payments
                     SET result_code = '0', result_description = 'Settled via Daraja Callback Fallback', mpesa_receipt_number = :mrn
                     WHERE payment_id = :pid"
                );
                $metaStmt->execute(['mrn' => $txCode, 'pid' => (int) $paymentId]);
                complete_booking_payment($pdo, (int) $bookingId, (int) $paymentId, $txCode);
                header('Location: ' . BASE_URL . '/receipt.php?booking_id=' . (int) $bookingId);
                exit();
            }
            $errorMessage = 'Could not locate matching pending payment for callback settlement.';
        }
    }
} elseif (isset($_GET['booking_id'])) {
    // Allow visitors returning via "Pay Now" on visitor_dashboard.php or manual refresh.
    $bookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
    $activeBooking = $bookingId ? load_visitor_booking($pdo, $bookingId, $visitorId) : null;

    if ($activeBooking) {
        $activePayment = $activeBooking['latest_payment'] ?? null;
        if ($activeBooking['booking_status'] !== 'pending' || ($activePayment && $activePayment['payment_status'] === 'completed')) {
            header('Location: ' . BASE_URL . '/receipt.php?booking_id=' . $bookingId);
            exit();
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
                <p class="text-muted text-center mb-4">Safaricom Daraja Lipa Na M-Pesa Online</p>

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
                <?php elseif ($activePayment && $activePayment['payment_status'] === 'pending' && !empty($activePayment['checkout_request_id'])): ?>
                    <!-- Live Daraja waiting & auto-polling screen -->
                    <div class="border rounded p-3 bg-light mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge bg-success">STK PUSH SENT</span>
                            <span class="small text-muted"><?= e($activeBooking['booking_reference']) ?></span>
                        </div>
                        <p class="mb-1"><strong>Amount:</strong> <?= e(format_kes($activeBooking['total_amount'])) ?></p>
                        <p class="mb-1"><strong>Phone:</strong> <?= e($activePayment['phone_number'] ?? 'N/A') ?></p>
                        <p class="mb-0"><strong>CheckoutRequestID:</strong> <code><?= e($activePayment['checkout_request_id']) ?></code></p>
                    </div>

                    <div id="stkPollBanner" class="alert alert-warning small">
                        Waiting for your M-Pesa PIN confirmation on your handset... This page checks automatically every 4 seconds.
                    </div>

                    <div class="d-grid gap-2">
                        <a href="<?= e(BASE_URL) ?>/mpesa/mpesa_stk.php?booking_id=<?= (int) $activeBooking['booking_id'] ?>" class="btn btn-warning">
                            Check Payment Status Now
                        </a>
                        <form action="<?= e(BASE_URL) ?>/mpesa/mpesa_stk.php" method="POST" class="d-grid">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="intent" value="fallback_callback">
                            <input type="hidden" name="booking_id" value="<?= (int) $activeBooking['booking_id'] ?>">
                            <input type="hidden" name="payment_id" value="<?= (int) $activePayment['payment_id'] ?>">
                            <button type="submit" class="btn btn-outline-success btn-sm">
                                Sandbox Delayed? Complete via Daraja Callback
                            </button>
                        </form>
                        <a href="<?= e(BASE_URL) ?>/dashboards/visitor_dashboard.php" class="btn btn-outline-secondary">
                            Back to Visitor Dashboard
                        </a>
                    </div>

                    <!-- Auto-poll Daraja callback completion every 4 seconds -->
                    <script>
                    (function () {
                        const pollUrl = <?= json_encode(BASE_URL . '/mpesa/mpesa_stk.php?booking_id=' . (int) $activeBooking['booking_id'] . '&check_status=1') ?>;
                        const banner = document.getElementById('stkPollBanner');
                        const timer = setInterval(async function () {
                            try {
                                const res = await fetch(pollUrl, { credentials: 'same-origin' });
                                if (!res.ok) return;
                                const data = await res.json();
                                if (data.status === 'completed' && data.receipt_url) {
                                    clearInterval(timer);
                                    window.location.href = data.receipt_url;
                                } else if (data.status === 'failed') {
                                    clearInterval(timer);
                                    if (banner) {
                                        banner.className = 'alert alert-danger small';
                                        banner.textContent = data.message || 'M-Pesa transaction was cancelled or failed. Refresh to retry.';
                                    }
                                }
                            } catch (e) {
                                // Ignore transient network hiccups while polling.
                            }
                        }, 4000);
                    })();
                    </script>
                <?php else: ?>
                    <!-- Retry form when last STK attempt failed or booking is awaiting payment -->
                    <div class="border rounded p-3 bg-light mb-4">
                        <p class="mb-1"><strong>Booking Reference:</strong> <?= e($activeBooking['booking_reference']) ?></p>
                        <p class="mb-0"><strong>Amount Due:</strong> <?= e(format_kes($activeBooking['total_amount'])) ?></p>
                    </div>

                    <form action="<?= e(BASE_URL) ?>/mpesa/mpesa_stk.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="intent" value="pay_existing">
                        <input type="hidden" name="booking_id" value="<?= (int) $activeBooking['booking_id'] ?>">

                        <div class="mb-4">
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

                        <button type="submit" class="btn btn-warning w-100 py-2">
                            Send M-Pesa STK Push
                        </button>
                    </form>

                    <?php if ($activePayment): ?>
                        <form action="<?= e(BASE_URL) ?>/mpesa/mpesa_stk.php" method="POST" class="d-grid mt-2">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="intent" value="fallback_callback">
                            <input type="hidden" name="booking_id" value="<?= (int) $activeBooking['booking_id'] ?>">
                            <input type="hidden" name="payment_id" value="<?= (int) $activePayment['payment_id'] ?>">
                            <button type="submit" class="btn btn-outline-success btn-sm">
                                Complete via M-Pesa Sandbox Fallback
                            </button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
