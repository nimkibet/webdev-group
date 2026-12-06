<?php
// Count total item quantities in the shopping cart (not just distinct keys).
$cartCount = 0;
if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $cartEntry) {
        $cartCount += max(1, (int) ($cartEntry['quantity'] ?? 1));
    }
}

// Get the current user's role from the active session.
$userRole = $_SESSION['role'] ?? null;

// Set the dashboard destination according to the user's role.
$dashboardLinks = [
    'visitor'  => BASE_URL . '/dashboards/visitor_dashboard.php',
    'provider' => BASE_URL . '/dashboards/provider_dashboard.php',
    'admin'    => BASE_URL . '/dashboards/admin_dashboard.php',
];

// Select the correct dashboard for the logged-in user.
$dashboardLink = $dashboardLinks[$userRole] ?? BASE_URL . '/login.php';
?>
<!-- Main navigation bar for KutusConnect. -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark no-print">
    <div class="container">
        <!-- Website brand name and home link. -->
        <a class="navbar-brand fw-bold" href="<?= e(BASE_URL) ?>/index.php">
            KutusConnect
        </a>

        <!-- Button for opening the menu on smaller screens. -->
        <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNavbar"
                aria-controls="mainNavbar"
                aria-expanded="false"
                aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- Navigation menu links. -->
        <div class="collapse navbar-collapse" id="mainNavbar">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item">
                    <a class="nav-link" href="<?= e(BASE_URL) ?>/index.php">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= e(BASE_URL) ?>/index.php#services">Services</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= e(BASE_URL) ?>/cart_checkout.php">
                        Cart
                        <span class="badge bg-warning text-dark"><?= (int) $cartCount ?></span>
                    </a>
                </li>

                <?php if ($userRole): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e($dashboardLink) ?>">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(BASE_URL) ?>/logout.php">Logout</a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(BASE_URL) ?>/login.php">Login</a>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-warning ms-lg-2" href="<?= e(BASE_URL) ?>/register.php">Register</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
