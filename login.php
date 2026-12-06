<?php
// Load the shared PDO database connection to verify user credentials against MySQL.
require_once __DIR__ . '/config/db_connect.php';

// Load the authentication guard so the PHP session is initialized cleanly.
require_once __DIR__ . '/includes/auth_guard.php';

// Define a local XSS escaping helper if auth_guard.php does not already declare e().
if (!function_exists('e')) {
    function e($value) {
        // Escape output with ENT_QUOTES and UTF-8 so echoed user/DB data cannot inject HTML/JS.
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

// Map each role to its dedicated dashboard page.
$roleDashboards = [
    'visitor'  => 'dashboards/visitor_dashboard.php',
    'provider' => 'dashboards/provider_dashboard.php',
    'admin'    => 'dashboards/admin_dashboard.php',
];

// Redirect users who are already logged in straight to their role dashboard.
if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    // Resolve the target dashboard path or fall back to index.php.
    $destination = $roleDashboards[$_SESSION['role']] ?? 'index.php';
    // Issue HTTP redirect and stop script execution.
    header('Location: ' . $destination);
    exit();
}

// Ensure a CSRF token exists in the current session for protecting the login form.
if (empty($_SESSION['csrf_token'])) {
    // Generate a 256-bit random token hex string.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Initialize error and status message variables for rendering alerts.
$errorMessage   = '';
$successMessage = '';
// Pre-fill sticky email from browser cookie if the user previously checked "Remember my email" (Lesson 8).
$stickyEmail    = trim((string) ($_COOKIE['kutus_remember_email'] ?? ''));

// Consume any one-time flash success message set by register.php.
if (!empty($_SESSION['flash_success'])) {
    $successMessage = $_SESSION['flash_success'];
    // Unset the flash message so it only displays once.
    unset($_SESSION['flash_success']);
} elseif (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
    // Show confirmation when redirected from logout.php.
    $successMessage = 'You have been logged out securely.';
} elseif (isset($_GET['registered']) && $_GET['registered'] === '1') {
    // Fallback confirmation if redirected after registration without session flash.
    $successMessage = 'Account created successfully! Please sign in below.';
}

// Handle form submission when the login form is posted.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Read the posted CSRF token.
    $submittedToken = $_POST['csrf_token'] ?? '';

    // Normalize the entered email for lookup and sticky display on failure.
    $stickyEmail = strtolower(trim($_POST['email'] ?? ''));
    // Read the raw password without trimming.
    $password = $_POST['password'] ?? '';

    // Verify CSRF token before checking credentials.
    if (!hash_equals($_SESSION['csrf_token'], (string) $submittedToken)) {
        $errorMessage = 'Invalid security token. Please refresh the page and try again.';
    } elseif (!filter_var($stickyEmail, FILTER_VALIDATE_EMAIL) || $password === '') {
        // Require a valid email address and non-empty password.
        $errorMessage = 'Please enter a valid email address and your password.';
    } else {
        try {
            // Prepare a parameterized query to fetch the user record by email (no SQL concatenation).
            $stmt = $pdo->prepare(
                'SELECT user_id, full_name, email, password_hash, role, account_status
                 FROM users
                 WHERE email = :email
                 LIMIT 1'
            );

            // Execute the prepared query with the bound email value.
            $stmt->execute(['email' => $stickyEmail]);

            // Fetch the user row as an associative array (or false if not found).
            $user = $stmt->fetch();

            // Verify that the user exists and the entered password matches the stored hash.
            if (!$user || !password_verify($password, $user['password_hash'])) {
                $errorMessage = 'Invalid email or password.';
            } elseif ($user['account_status'] !== 'active') {
                // Enforce active account status check so suspended/inactive accounts cannot sign in.
                $errorMessage = 'Your account is currently ' . $user['account_status'] . '. Please contact the administrator.';
            } else {
                // Regenerate the session ID after login to prevent session fixation attacks.
                session_regenerate_id(true);

                // Rotate the CSRF token for the newly authenticated session.
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                // Store essential RBAC and user identity fields in $_SESSION.
                $_SESSION['user_id']   = (int) $user['user_id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email']     = $user['email'];
                $_SESSION['role']      = $user['role'];

                // For providers, also store provider_id in session when a provider profile exists.
                if ($user['role'] === 'provider') {
                    $provStmt = $pdo->prepare(
                        'SELECT provider_id FROM providers WHERE user_id = :user_id LIMIT 1'
                    );
                    $provStmt->execute(['user_id' => (int) $user['user_id']]);
                    $providerRow = $provStmt->fetch();

                    // Save provider_id if found so provider dashboard queries have immediate access.
                    if ($providerRow) {
                        $_SESSION['provider_id'] = (int) $providerRow['provider_id'];
                    }
                }

                // Save or clear the "Remember my email" browser cookie (Lesson 8: Cookies & Sessions).
                if (!empty($_POST['remember_email'])) {
                    setcookie('kutus_remember_email', $user['email'], [
                        'expires'  => time() + (30 * 24 * 60 * 60),
                        'path'     => '/',
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                } elseif (isset($_COOKIE['kutus_remember_email'])) {
                    setcookie('kutus_remember_email', '', [
                        'expires'  => time() - 3600,
                        'path'     => '/',
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                }

                // Resume intended page if user was redirected here, otherwise go to role dashboard.
                $redirectPath = $roleDashboards[$user['role']] ?? 'index.php';
                if (!empty($_SESSION['redirect_after_login'])) {
                    $savedTarget = (string) $_SESSION['redirect_after_login'];
                    unset($_SESSION['redirect_after_login']);
                    // Allow only internal relative paths (prevents open redirect attacks).
                    if (str_starts_with($savedTarget, '/') && !str_starts_with($savedTarget, '//')) {
                        $redirectPath = $savedTarget;
                    }
                }
                header('Location: ' . $redirectPath);
                exit();
            }
        } catch (PDOException $ex) {
            // Log database errors privately without revealing sensitive SQL info to the browser.
            error_log('Login error: ' . $ex->getMessage());
            $errorMessage = 'Unable to sign in right now. Please try again later.';
        }
    }
}

// Set the page title for includes/header.php.
$pageTitle = 'Login';

// Load shared head markup and Bootstrap 5 CSS.
require_once __DIR__ . '/includes/header.php';

// Load shared navbar.
require_once __DIR__ . '/includes/navbar.php';
?>

<!-- Main container for the login card. -->
<main class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="card service-card shadow-sm p-4">
                <h1 class="section-title text-center mb-2">Welcome Back</h1>
                <p class="text-muted text-center mb-4">
                    Sign in to access your KutusConnect dashboard
                </p>

                <?php if ($successMessage !== ''): ?>
                    <!-- Display escaped success alert (e.g., after registration or logout). -->
                    <div class="alert alert-success" role="alert">
                        <?= e($successMessage) ?>
                    </div>
                <?php endif; ?>

                <?php if ($errorMessage !== ''): ?>
                    <!-- Display escaped authentication or validation error message. -->
                    <div class="alert alert-danger" role="alert">
                        <?= e($errorMessage) ?>
                    </div>
                <?php endif; ?>

                <!-- Login form protected by CSRF token and client-side JS validation. -->
                <form id="loginForm" method="POST" action="login.php" novalidate>
                    <!-- Hidden CSRF token validated on submission. -->
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <!-- Sticky email input field. -->
                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold">Email Address</label>
                        <input
                            type="email"
                            name="email"
                            id="email"
                            class="form-control"
                            placeholder="you@example.com"
                            value="<?= e($stickyEmail) ?>"
                            required
                        >
                        <div class="invalid-feedback">Please enter a valid email address.</div>
                    </div>

                    <!-- Password input field. -->
                    <div class="mb-3">
                        <label for="password" class="form-label fw-semibold">Password</label>
                        <input
                            type="password"
                            name="password"
                            id="password"
                            class="form-control"
                            minlength="8"
                            placeholder="Enter your password"
                            required
                        >
                        <div class="invalid-feedback">Password must be at least 8 characters long.</div>
                    </div>

                    <!-- Remember my email cookie option (demonstrates PHP setcookie alongside $_SESSION). -->
                    <div class="form-check mb-3">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            name="remember_email"
                            value="1"
                            id="rememberEmail"
                            <?= $stickyEmail !== '' ? 'checked' : '' ?>
                        >
                        <label class="form-check-label small" for="rememberEmail">
                            Remember my email on this device (Cookie)
                        </label>
                    </div>

                    <!-- Submit button matching the Mt. Kenya gold theme. -->
                    <button type="submit" class="btn btn-warning w-100 py-2">
                        Sign In
                    </button>
                </form>

                <!-- One-click Demo Quick-Fill buttons populated via assets/js/app.js. -->
                <hr class="my-4">
                <div class="text-center">
                    <p class="small text-muted fw-semibold mb-2">
                        Demo Quick-Fill (Seeded Accounts &bull; Password: <code>Password123</code>)
                    </p>
                    <div class="d-grid gap-2 d-sm-flex justify-content-sm-center">
                        <!-- Quick-fill button for Demo Visitor from database.sql. -->
                        <button
                            type="button"
                            class="btn btn-outline-success btn-sm"
                            data-demo-email="visitor@kutusconnect.test"
                            data-demo-password="Password123"
                        >
                            Demo Visitor
                        </button>

                        <!-- Quick-fill button for Demo Provider from database.sql. -->
                        <button
                            type="button"
                            class="btn btn-outline-success btn-sm"
                            data-demo-email="provider@kutusconnect.test"
                            data-demo-password="Password123"
                        >
                            Demo Provider
                        </button>

                        <!-- Quick-fill button for Demo Admin from database.sql. -->
                        <button
                            type="button"
                            class="btn btn-outline-dark btn-sm"
                            data-demo-email="admin@kutusconnect.test"
                            data-demo-password="Password123"
                        >
                            Demo Admin
                        </button>
                    </div>
                </div>

                <!-- Link to registration page for new users. -->
                <p class="text-center mt-4 mb-0">
                    New to KutusConnect?
                    <a href="register.php" class="fw-semibold text-success text-decoration-none">Create an account</a>
                </p>
            </div>
        </div>
    </div>
</main>

<?php
// Load the shared footer and Bootstrap + app.js scripts.
require_once __DIR__ . '/includes/footer.php';
?>
