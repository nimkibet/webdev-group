<?php
// dashboards/admin_dashboard.php
// Administrator dashboard: Provider verification, User governance, and 3 Printable SQL Reports.
// Owner: Nimrod Kibet (Member 6) | Branch: feat/admin-reports-and-qa

// Load centralized PDO MySQL connection ($pdo) and configuration constants (BASE_URL).
require_once __DIR__ . '/../config/db_connect.php';
// Load session initialization, RBAC guard (requireRole), CSRF helpers, and XSS escaping e().
require_once __DIR__ . '/../includes/auth_guard.php';

// Enforce Administrator-only access; visitors and providers are blocked with HTTP 403 / redirect.
requireRole(['admin']);

// Store the logged-in administrator's user_id as an integer for safe comparisons.
$adminId = (int) $_SESSION['user_id'];

// Helper function to save a one-time alert message in $_SESSION across Post/Redirect/Get.
function admin_flash(string $type, string $message): void
{
    // Store Bootstrap alert type ('success', 'danger', 'warning') and text in session.
    $_SESSION['admin_flash'] = ['type' => $type, 'msg' => $message];
}

// Helper function to redirect back to admin_dashboard.php cleanly after POST actions.
function admin_redirect_self(): void
{
    // Prefix redirect with BASE_URL when defined, otherwise fall back to relative filename.
    $base = defined('BASE_URL') ? BASE_URL : '';
    header('Location: ' . $base . '/dashboards/admin_dashboard.php');
    // Stop script execution immediately so no further HTML or queries run after redirect.
    exit;
}

// ---------------------------------------------------------------------------
// POST HANDLERS: Provider Verification & User Account Status Governance
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Reject any POST request that does not carry a valid session CSRF token.
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        admin_flash('danger', 'Security token invalid or expired. Please refresh and try again.');
        admin_redirect_self();
    }

    // Read the requested administrative action name.
    $action = trim((string) ($_POST['action'] ?? ''));

    // ACTION 1: Approve, reject, or reset a Kutus service provider's verification_status.
    if ($action === 'set_provider_status') {
        // Validate provider_id as a positive integer.
        $providerId = filter_input(INPUT_POST, 'provider_id', FILTER_VALIDATE_INT);
        // Read target verification_status and validate against ENUM allowlist.
        $newVerification = trim((string) ($_POST['verification_status'] ?? ''));
        $allowedVerifications = ['pending', 'verified', 'rejected'];

        if (!$providerId || !in_array($newVerification, $allowedVerifications, true)) {
            admin_flash('danger', 'Invalid provider verification request.');
            admin_redirect_self();
        }

        // Update providers.verification_status using a prepared statement (prevents SQLi).
        $stmt = $pdo->prepare('UPDATE providers SET verification_status = :status WHERE provider_id = :pid');
        $stmt->execute([':status' => $newVerification, ':pid' => $providerId]);

        admin_flash('success', 'Provider #' . $providerId . ' status updated to ' . strtoupper($newVerification) . '.');
        admin_redirect_self();
    }

    // ACTION 2: Activate or suspend a platform user account (users.account_status).
    if ($action === 'set_user_status') {
        // Validate target user_id as a positive integer.
        $targetUserId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
        // Validate target account_status against ENUM allowlist.
        $newAccountStatus = trim((string) ($_POST['account_status'] ?? ''));
        $allowedStatuses = ['active', 'inactive', 'suspended'];

        if (!$targetUserId || !in_array($newAccountStatus, $allowedStatuses, true)) {
            admin_flash('danger', 'Invalid user account status request.');
            admin_redirect_self();
        }

        // Prevent the signed-in admin from locking themselves out of the platform.
        if ($targetUserId === $adminId) {
            admin_flash('warning', 'You cannot suspend or deactivate your own administrator account.');
            admin_redirect_self();
        }

        // Update users.account_status via parameterized PDO prepared statement.
        $stmt = $pdo->prepare('UPDATE users SET account_status = :status WHERE user_id = :uid');
        $stmt->execute([':status' => $newAccountStatus, ':uid' => $targetUserId]);

        admin_flash('success', 'User #' . $targetUserId . ' account status updated to ' . strtoupper($newAccountStatus) . '.');
        admin_redirect_self();
    }

    // Fallback when an unrecognized POST action is submitted.
    admin_flash('warning', 'Unknown administrative action.');
    admin_redirect_self();
}

// ---------------------------------------------------------------------------
// KPI SUMMARY METRICS
// ---------------------------------------------------------------------------
$kpiRow = $pdo->query("
    SELECT
        (SELECT COUNT(*) FROM users) AS total_users,
        (SELECT COUNT(*) FROM providers WHERE verification_status = 'verified') AS verified_providers,
        (SELECT COUNT(*) FROM providers WHERE verification_status = 'pending') AS pending_providers,
        (SELECT COALESCE(SUM(total_amount), 0) FROM bookings WHERE booking_status IN ('confirmed', 'completed')) AS gross_bookings,
        (SELECT COALESCE(SUM(commission_amount), 0) FROM commissions) AS total_commission
")->fetch();

// ---------------------------------------------------------------------------
// REPORT 1: Financial Revenue & Commission Report (Grouped by Service Category)
// Calculates paid bookings volume, 10% platform commission, and 90% provider payout.
// ---------------------------------------------------------------------------
$reportRevenue = $pdo->query("
    SELECT
        l.category,
        COUNT(DISTINCT b.booking_id) AS paid_bookings_count,
        COALESCE(SUM(bi.subtotal), 0) AS gross_revenue,
        ROUND(COALESCE(SUM(bi.subtotal), 0) * 0.10, 2) AS platform_fee_10pct,
        ROUND(COALESCE(SUM(bi.subtotal), 0) * 0.90, 2) AS provider_payout_90pct
    FROM listings l
    LEFT JOIN booking_items bi ON bi.listing_id = l.listing_id
    LEFT JOIN bookings b ON b.booking_id = bi.booking_id
        AND b.booking_status IN ('confirmed', 'completed')
    GROUP BY l.category
    ORDER BY gross_revenue DESC
")->fetchAll();

// Compute grand totals across all categories for the Report 1 footer row.
$revTotals = ['count' => 0, 'gross' => 0.0, 'fee' => 0.0, 'payout' => 0.0];
foreach ($reportRevenue as $row) {
    $revTotals['count'] += (int) $row['paid_bookings_count'];
    $revTotals['gross'] += (float) $row['gross_revenue'];
    $revTotals['fee'] += (float) $row['platform_fee_10pct'];
    $revTotals['payout'] += (float) $row['provider_payout_90pct'];
}

// ---------------------------------------------------------------------------
// REPORT 2: Booking Conversion & Status Report
// Breakdown across Pending, Confirmed, Completed, Cancelled + Conversion Rate %.
// ---------------------------------------------------------------------------
$bookingStatusRows = $pdo->query("
    SELECT
        booking_status,
        COUNT(*) AS order_count,
        COALESCE(SUM(total_amount), 0) AS total_value
    FROM bookings
    GROUP BY booking_status
")->fetchAll();

// Pre-populate all 4 booking ENUM statuses so zero-count rows still display cleanly.
$statusSummary = [
    'pending'   => ['count' => 0, 'value' => 0.0],
    'confirmed' => ['count' => 0, 'value' => 0.0],
    'completed' => ['count' => 0, 'value' => 0.0],
    'cancelled' => ['count' => 0, 'value' => 0.0],
];
$totalBookingsAll = 0;
$totalValueAll = 0.0;

foreach ($bookingStatusRows as $bsr) {
    $st = $bsr['booking_status'];
    if (isset($statusSummary[$st])) {
        $statusSummary[$st]['count'] = (int) $bsr['order_count'];
        $statusSummary[$st]['value'] = (float) $bsr['total_value'];
        $totalBookingsAll += (int) $bsr['order_count'];
        $totalValueAll += (float) $bsr['total_value'];
    }
}

// Conversion rate = percentage of all created bookings that reached Confirmed or Completed.
$convertedCount = $statusSummary['confirmed']['count'] + $statusSummary['completed']['count'];
$conversionRatePct = $totalBookingsAll > 0 ? round(($convertedCount / $totalBookingsAll) * 100, 1) : 0.0;

// ---------------------------------------------------------------------------
// REPORT 3: Provider Activity & Performance Report
// Aggregates active listings, completed orders, gross revenue, and AVG review rating.
// ---------------------------------------------------------------------------
$reportProviders = $pdo->query("
    SELECT
        p.provider_id,
        p.business_name,
        p.location,
        p.verification_status,
        (
            SELECT COUNT(*)
            FROM listings l2
            WHERE l2.provider_id = p.provider_id AND l2.availability_status = 'available'
        ) AS active_listings_count,
        (
            SELECT COUNT(DISTINCT b2.booking_id)
            FROM booking_items bi2
            INNER JOIN listings l3 ON bi2.listing_id = l3.listing_id
            INNER JOIN bookings b2 ON bi2.booking_id = b2.booking_id
            WHERE l3.provider_id = p.provider_id AND b2.booking_status = 'completed'
        ) AS completed_orders_count,
        (
            SELECT COALESCE(SUM(bi3.subtotal), 0)
            FROM booking_items bi3
            INNER JOIN listings l4 ON bi3.listing_id = l4.listing_id
            INNER JOIN bookings b3 ON bi3.booking_id = b3.booking_id
            WHERE l4.provider_id = p.provider_id AND b3.booking_status IN ('confirmed', 'completed')
        ) AS total_revenue,
        (
            SELECT ROUND(AVG(r2.rating), 2)
            FROM reviews r2
            INNER JOIN listings l5 ON r2.listing_id = l5.listing_id
            WHERE l5.provider_id = p.provider_id
        ) AS avg_rating
    FROM providers p
    ORDER BY total_revenue DESC, completed_orders_count DESC
")->fetchAll();

// ---------------------------------------------------------------------------
// GOVERNANCE TABLES DATA: Providers & Users
// ---------------------------------------------------------------------------
$providersList = $pdo->query("
    SELECT p.*, u.full_name AS owner_name, u.email AS owner_email
    FROM providers p
    INNER JOIN users u ON p.user_id = u.user_id
    ORDER BY FIELD(p.verification_status, 'pending', 'verified', 'rejected'), p.created_at DESC
")->fetchAll();

$usersList = $pdo->query("
    SELECT user_id, full_name, email, role, account_status, created_at
    FROM users
    ORDER BY created_at DESC
")->fetchAll();

// Read and clear any one-time admin flash alert.
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

// Set page title and load shared HTML head + top navigation bar.
$pageTitle = 'Admin Dashboard & Reports';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<!-- Main Admin Dashboard container -->
<main class="container my-4">
    <!-- Top title bar with browser Print button (hidden on paper via .no-print) -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h1 class="h3 fw-bold text-success mb-1">Administrator Dashboard &amp; Reports</h1>
            <p class="text-muted small mb-0">Verify Kutus providers, govern user accounts, and print SPI 2301 operational reports.</p>
        </div>
        <div class="no-print">
            <button type="button" onclick="window.print()" class="btn btn-success btn-sm fw-semibold">
                Print All Reports
            </button>
        </div>
    </div>

    <?php if ($flash): ?>
        <!-- Escaped one-time feedback banner -->
        <div class="alert alert-<?= e($flash['type']) ?> no-print"><?= e($flash['msg']) ?></div>
    <?php endif; ?>

    <!-- KPI Summary Cards Row -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm p-3 text-center">
                <div class="small text-muted">Total Users</div>
                <div class="fs-3 fw-bold"><?= (int) $kpiRow['total_users'] ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm p-3 text-center">
                <div class="small text-muted">Verified / Pending Providers</div>
                <div class="fs-4 fw-bold text-success">
                    <?= (int) $kpiRow['verified_providers'] ?>
                    <span class="fs-6 text-warning">/ <?= (int) $kpiRow['pending_providers'] ?> pending</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm p-3 text-center">
                <div class="small text-muted">Confirmed + Completed Sales</div>
                <div class="fs-5 fw-bold"><?= e(format_kes($kpiRow['gross_bookings'])) ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm p-3 text-center">
                <div class="small text-muted">Recorded 10% Commissions</div>
                <div class="fs-5 fw-bold text-success"><?= e(format_kes($kpiRow['total_commission'])) ?></div>
            </div>
        </div>
    </div>

    <!-- =================================================================== -->
    <!-- SECTION 1: 3 REQUIRED PRINTABLE SQL AGGREGATION REPORTS             -->
    <!-- =================================================================== -->
    <section class="mb-5">
        <h2 class="h4 fw-bold mb-3">System Analytical Reports</h2>

        <!-- REPORT 1: Financial Revenue & Commission Report -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <div>
                    <h3 class="h6 fw-bold mb-0">1. Financial Revenue &amp; Commission Report (By Category)</h3>
                    <small class="text-muted">Aggregates confirmed/completed bookings, 10% platform commission, and 90% provider payouts.</small>
                </div>
                <button type="button" onclick="window.print()" class="btn btn-outline-success btn-sm no-print">Print</button>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr>
                            <th>Category</th>
                            <th class="text-center">Paid Bookings</th>
                            <th class="text-end">Gross Revenue (100%)</th>
                            <th class="text-end">Platform Fee (10%)</th>
                            <th class="text-end">Provider Payout (90%)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($reportRevenue)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-3">No listing/revenue data recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($reportRevenue as $rr): ?>
                                <tr>
                                    <td class="fw-semibold text-capitalize"><?= e($rr['category']) ?></td>
                                    <td class="text-center"><?= (int) $rr['paid_bookings_count'] ?></td>
                                    <td class="text-end"><?= e(format_kes($rr['gross_revenue'])) ?></td>
                                    <td class="text-end text-success fw-semibold"><?= e(format_kes($rr['platform_fee_10pct'])) ?></td>
                                    <td class="text-end"><?= e(format_kes($rr['provider_payout_90pct'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-success fw-bold">
                            <td>TOTAL PLATFORM</td>
                            <td class="text-center"><?= $revTotals['count'] ?></td>
                            <td class="text-end"><?= e(format_kes($revTotals['gross'])) ?></td>
                            <td class="text-end"><?= e(format_kes($revTotals['fee'])) ?></td>
                            <td class="text-end"><?= e(format_kes($revTotals['payout'])) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- REPORT 2: Booking Conversion & Status Report -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h3 class="h6 fw-bold mb-0">2. Booking Conversion &amp; Status Report</h3>
                    <small class="text-muted">Breakdown of Pending, Confirmed, Completed, and Cancelled bookings.</small>
                </div>
                <span class="badge bg-success fs-6">Conversion Rate: <?= e((string) $conversionRatePct) ?>%</span>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr>
                            <th>Booking Status</th>
                            <th class="text-center">Order Count</th>
                            <th class="text-center">Share (%)</th>
                            <th class="text-end">Total Booking Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($statusSummary as $statusKey => $info): ?>
                            <?php $sharePct = $totalBookingsAll > 0 ? round(($info['count'] / $totalBookingsAll) * 100, 1) : 0.0; ?>
                            <tr>
                                <td class="fw-semibold text-uppercase"><?= e($statusKey) ?></td>
                                <td class="text-center"><?= $info['count'] ?></td>
                                <td class="text-center"><?= e((string) $sharePct) ?>%</td>
                                <td class="text-end"><?= e(format_kes($info['value'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-light fw-bold">
                            <td>TOTAL BOOKINGS (Converted = <?= $convertedCount ?>)</td>
                            <td class="text-center"><?= $totalBookingsAll ?></td>
                            <td class="text-center">100%</td>
                            <td class="text-end"><?= e(format_kes($totalValueAll)) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- REPORT 3: Provider Activity & Performance Report -->
        <div class="card shadow-sm">
            <div class="card-header bg-white">
                <h3 class="h6 fw-bold mb-0">3. Provider Activity &amp; Performance Report</h3>
                <small class="text-muted">Active listings count, completed orders, gross revenue, and average customer star rating per provider.</small>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr>
                            <th>Business Name</th>
                            <th>Location</th>
                            <th class="text-center">Verification</th>
                            <th class="text-center">Active Listings</th>
                            <th class="text-center">Completed Orders</th>
                            <th class="text-end">Total Revenue</th>
                            <th class="text-center">Avg Rating</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($reportProviders)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-3">No providers registered yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($reportProviders as $rp): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($rp['business_name']) ?></td>
                                    <td class="small text-muted"><?= e($rp['location'] ?: 'Kutus') ?></td>
                                    <td class="text-center">
                                        <span class="badge bg-<?= $rp['verification_status'] === 'verified' ? 'success' : ($rp['verification_status'] === 'rejected' ? 'danger' : 'warning text-dark') ?>">
                                            <?= e(ucfirst($rp['verification_status'])) ?>
                                        </span>
                                    </td>
                                    <td class="text-center"><?= (int) $rp['active_listings_count'] ?></td>
                                    <td class="text-center"><?= (int) $rp['completed_orders_count'] ?></td>
                                    <td class="text-end fw-semibold text-success"><?= e(format_kes($rp['total_revenue'])) ?></td>
                                    <td class="text-center">
                                        <?= $rp['avg_rating'] !== null ? e((string) $rp['avg_rating']) . ' / 5' : '<span class="text-muted small">No reviews</span>' ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- =================================================================== -->
    <!-- SECTION 2: PROVIDER VERIFICATION & USER GOVERNANCE (Hidden in Print)-->
    <!-- =================================================================== -->
    <section class="no-print">
        <div class="row g-4">
            <!-- Provider Verification Panel -->
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-bold">Kutus Provider Verification</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th>Business &amp; Owner</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($providersList)): ?>
                                    <tr><td colspan="3" class="text-center text-muted py-3">No providers found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($providersList as $prov): ?>
                                        <tr>
                                            <td>
                                                <div class="fw-semibold"><?= e($prov['business_name']) ?></div>
                                                <small class="text-muted"><?= e($prov['owner_name']) ?> &bull; <?= e($prov['license_no'] ?? 'No license') ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?= $prov['verification_status'] === 'verified' ? 'success' : ($prov['verification_status'] === 'rejected' ? 'danger' : 'warning text-dark') ?>">
                                                    <?= e(ucfirst($prov['verification_status'])) ?>
                                                </span>
                                            </td>
                                            <td class="text-end">
                                                <form method="POST" class="d-inline-flex gap-1">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="set_provider_status">
                                                    <input type="hidden" name="provider_id" value="<?= (int) $prov['provider_id'] ?>">
                                                    <?php if ($prov['verification_status'] !== 'verified'): ?>
                                                        <button type="submit" name="verification_status" value="verified" class="btn btn-success btn-sm">Verify</button>
                                                    <?php endif; ?>
                                                    <?php if ($prov['verification_status'] !== 'rejected'): ?>
                                                        <button type="submit" name="verification_status" value="rejected" class="btn btn-outline-danger btn-sm">Reject</button>
                                                    <?php endif; ?>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- User Account Governance Panel -->
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-bold">Platform User Accounts</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th>User</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($usersList as $u): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?= e($u['full_name']) ?></div>
                                            <small class="text-muted"><?= e($u['email']) ?></small>
                                        </td>
                                        <td class="text-uppercase small fw-semibold"><?= e($u['role']) ?></td>
                                        <td>
                                            <span class="badge bg-<?= $u['account_status'] === 'active' ? 'success' : 'danger' ?>">
                                                <?= e(ucfirst($u['account_status'])) ?>
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <?php if ((int) $u['user_id'] === $adminId): ?>
                                                <span class="small text-muted">Current Admin</span>
                                            <?php else: ?>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="set_user_status">
                                                    <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                                    <?php if ($u['account_status'] === 'active'): ?>
                                                        <button type="submit" name="account_status" value="suspended" class="btn btn-outline-danger btn-sm">Suspend</button>
                                                    <?php else: ?>
                                                        <button type="submit" name="account_status" value="active" class="btn btn-outline-success btn-sm">Activate</button>
                                                    <?php endif; ?>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<?php
// Load shared footer and Bootstrap scripts.
require_once __DIR__ . '/../includes/footer.php';
?>
