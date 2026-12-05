
<?php
// Count items in the shopping cart.
$cartCount = isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
// Get the current user's role from the active session.
$userRole = $_SESSION['role'] ?? null;

// Set the dashboard destination according to the user's role.
$dashboardLinks = [
    'visitor' => BASE_URL . '/dashboards/visitor_dashboard.php',
    'provider' => BASE_URL . '/dashboards/provider_dashboard.php',
    'admin' => BASE_URL . '/dashboards/admin_dashboard.php'
];

// Select the correct dashboard for the logged-in user.
$dashboardLink = $dashboardLinks[$userRole] ?? BASE_URL . '/login.php';
?>

<!-- Main navigation bar for KutusConnect. -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">

        <!-- Website brand name and home link. -->
        <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>/index.php">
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

                <!-- Link to the homepage. -->
                <li class="nav-item">
                    <a class="nav-link" href="<?= BASE_URL ?>/index.php">Home</a>
                </li>

                <!-- Link to available services. -->
                <li class="nav-item">
                   <a class="nav-link" href="<?= BASE_URL ?>/index.php">Services</a>
                </li>

                <!-- Shopping cart with live item count. -->
                <li class="nav-item">
                   <a class="nav-link" href="<?= BASE_URL ?>/cart_checkout.php">
                        Cart
                        <span class="badge bg-warning text-dark">
                            <?= $cartCount ?>
                        </span>
                    </a>
                </li>

                <?php if ($userRole): ?>

                    <!-- Dashboard link for logged-in users. -->
                    <li class="nav-item">
                        <a class="nav-link" href="<?= htmlspecialchars($dashboardLink, ENT_QUOTES, 'UTF-8') ?>">
                            Dashboard
                        </a>
                    </li>

                    <!-- Logout link. -->
                    <li class="nav-item">
                      <a class="nav-link" href="<?= BASE_URL ?>/logout.php">Logout</a>
                    </li>

                <?php else: ?>

                    <!-- Login and registration links for guests. -->
                    <li class="nav-item">
                      <a class="nav-link" href="<?= BASE_URL ?>/login.php">Login</a>  
                    </li>

                    <li class="nav-item">
                        <a class="btn btn-warning ms-lg-2" href="<?= BASE_URL ?>/register.php">
                           Register
                        </a>
                    </li>
                      
                            
                        
                    

                <?php endif; ?>

            </ul>
        </div>
    </div>
</nav>
