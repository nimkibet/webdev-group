<?php
// Load database connection and session/auth guard.
require_once __DIR__ . '/config/db_connect.php';
require_once __DIR__ . '/includes/auth_guard.php';

// Only authenticated users may view booking receipts.
requireLogin();

$bookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
if (!$bookingId || $bookingId < 1) {
    http_response_code(400);
    exit('Invalid booking ID.');
}

// Fetch the booking header and visitor details.
$bookingStmt = $pdo->prepare(
    'SELECT b.*, u.full_name, u.email
     FROM bookings b
     JOIN users u ON b.user_id = u.user_id
     WHERE b.booking_id = :booking_id
     LIMIT 1'
);
$bookingStmt->execute(['booking_id' => $bookingId]);
$booking = $bookingStmt->fetch();

if (!$booking) {
    http_response_code(404);
    exit('Booking not found.');
}

// Enforce strict ownership: only the booking owner or an admin may view this receipt.
$isOwner = (int) $booking['user_id'] === (int) $_SESSION['user_id'];
$isAdmin = ($_SESSION['role'] ?? '') === 'admin';
if (!$isOwner && !$isAdmin) {
    http_response_code(403);
    exit('Access denied. You do not have permission to view this receipt.');
}

// Fetch the completed payment first, or fall back to the most recent payment attempt.
$payStmt = $pdo->prepare(
    "SELECT *
     FROM payments
     WHERE booking_id = :booking_id
     ORDER BY (payment_status = 'completed') DESC, payment_id DESC
     LIMIT 1"
);
$payStmt->execute(['booking_id' => $bookingId]);
$payment = $payStmt->fetch();

// Fetch itemized services included in this booking.
$itemsStmt = $pdo->prepare(
    'SELECT
        bi.quantity,
        bi.unit_price,
        bi.subtotal,
        bi.service_date,
        l.title,
        l.category,
        p.business_name
     FROM booking_items bi
     JOIN listings l ON bi.listing_id = l.listing_id
     JOIN providers p ON l.provider_id = p.provider_id
     WHERE bi.booking_id = :booking_id
     ORDER BY bi.booking_item_id ASC'
);
$itemsStmt->execute(['booking_id' => $bookingId]);
$items = $itemsStmt->fetchAll();

$dashboardPaths = [
    'visitor'  => BASE_URL . '/dashboards/visitor_dashboard.php',
    'provider' => BASE_URL . '/dashboards/provider_dashboard.php',
    'admin'    => BASE_URL . '/dashboards/admin_dashboard.php',
];
$dashboardUrl = $dashboardPaths[$_SESSION['role'] ?? ''] ?? (BASE_URL . '/index.php');

$bookingBadgeMap = [
    'confirmed' => 'success',
    'completed' => 'success',
    'cancelled' => 'danger',
    'pending'   => 'warning text-dark',
];
$bookingBadgeClass = $bookingBadgeMap[$booking['booking_status']] ?? 'secondary';

$paymentBadgeMap = [
    'completed' => 'success',
    'failed'    => 'danger',
    'refunded'  => 'secondary',
    'pending'   => 'warning text-dark',
];
$paymentStatus = $payment['payment_status'] ?? 'pending';
$paymentBadgeClass = $paymentBadgeMap[$paymentStatus] ?? 'secondary';
$mpesaCode = $payment ? ($payment['transaction_code'] ?: ($payment['mpesa_receipt_number'] ?? '')) : '';
$mpesaCodeLabel = $mpesaCode !== '' ? $mpesaCode : ($paymentStatus === 'failed' ? 'N/A' : 'Pending');

$pageTitle = 'Booking Receipt - ' . $booking['booking_reference'];
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <div class="card service-card shadow-sm p-4 p-md-5" style="transform: none;">
                <div class="d-flex flex-wrap justify-content-between align-items-start border-bottom pb-3 mb-4 gap-3">
                    <div>
                        <h1 class="section-title mb-1">KutusConnect Receipt</h1>
                        <p class="text-muted mb-0">
                            <?= $paymentStatus === 'completed' ? 'Official Booking &amp; Payment Confirmation' : 'Booking &amp; Payment Summary' ?>
                        </p>
                    </div>
                    <div class="text-md-end">
                        <div class="fw-bold fs-5"><?= e($booking['booking_reference']) ?></div>
                        <div class="small text-muted">
                            Date: <?= e(date('d M Y, h:i A', strtotime((string) $booking['booking_date']))) ?>
                        </div>
                        <span class="badge bg-<?= e($bookingBadgeClass) ?> mt-1">
                            Booking: <?= e(ucfirst($booking['booking_status'])) ?>
                        </span>
                    </div>
                </div>

                <!-- Visitor & payment metadata -->
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <h6 class="text-uppercase text-muted small fw-bold">Billed To</h6>
                        <p class="mb-1 fw-semibold"><?= e($booking['full_name']) ?></p>
                        <p class="mb-0 text-muted small"><?= e($booking['email']) ?></p>
                    </div>
                    <div class="col-md-6 text-md-end">
                        <h6 class="text-uppercase text-muted small fw-bold">Payment Details</h6>
                        <?php if ($payment): ?>
                            <p class="mb-1">
                                Method: <strong><?= e(strtoupper($payment['payment_method'])) ?></strong>
                                &bull; Status:
                                <span class="badge bg-<?= e($paymentBadgeClass) ?>">
                                    <?= e(ucfirst($paymentStatus)) ?>
                                </span>
                            </p>
                            <p class="mb-1 small">
                                M-Pesa Code:
                                <strong><?= e($mpesaCodeLabel) ?></strong>
                            </p>
                            <?php if (!empty($payment['phone_number'])): ?>
                                <p class="mb-0 small text-muted">Phone: <?= e($payment['phone_number']) ?></p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="mb-0 text-muted small">No payment record found yet.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Itemized booking lines -->
                <div class="table-responsive mb-4">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Service</th>
                                <th>Provider</th>
                                <th class="text-nowrap">Service Date</th>
                                <th class="text-center">Qty</th>
                                <th class="text-end text-nowrap">Unit Price</th>
                                <th class="text-end text-nowrap">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $item): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($item['title']) ?></div>
                                        <div class="small text-muted"><?= e(ucfirst($item['category'])) ?></div>
                                    </td>
                                    <td><?= e($item['business_name']) ?></td>
                                    <td class="text-nowrap"><?= e($item['service_date'] ?: 'Flexible') ?></td>
                                    <td class="text-center"><?= (int) $item['quantity'] ?></td>
                                    <td class="text-end text-nowrap"><?= e(format_kes($item['unit_price'])) ?></td>
                                    <td class="text-end fw-semibold text-nowrap"><?= e(format_kes($item['subtotal'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="5" class="text-end fs-5">Total Amount</th>
                                <th class="text-end fs-5 text-success text-nowrap"><?= e(format_kes($booking['total_amount'])) ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Action buttons (hidden automatically when printing via style.css .no-print) -->
                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center no-print">
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" onclick="window.print()" class="btn btn-warning">
                            Print Receipt
                        </button>
                        <?php if ($booking['booking_status'] === 'pending' && $isOwner): ?>
                            <a href="<?= e(BASE_URL) ?>/mpesa/mpesa_stk.php?booking_id=<?= (int) $booking['booking_id'] ?>" class="btn btn-success">
                                Complete M-Pesa Payment
                            </a>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?= e($dashboardUrl) ?>" class="btn btn-outline-success">Back to Dashboard</a>
                        <a href="<?= e(BASE_URL) ?>/index.php#services" class="btn btn-outline-secondary">Explore Services</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
