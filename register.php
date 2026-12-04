<?php
// Load the shared PDO database connection so we can query and insert users/providers.
require_once __DIR__ . '/config/db_connect.php';

// Load the authentication guard so the session is started consistently across pages.
require_once __DIR__ . '/includes/auth_guard.php';

// Define an XSS output escaping helper locally if not already provided by auth_guard.php.
if (!function_exists('e')) {
    function e($value) {
        // Convert special HTML characters into safe entities using UTF-8 to prevent XSS.
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

// Map each user role to its dedicated dashboard path for automatic redirection.
$roleDashboards = [
    'visitor'  => 'dashboards/visitor_dashboard.php',
    'provider' => 'dashboards/provider_dashboard.php',
    'admin'    => 'dashboards/admin_dashboard.php',
];

// Redirect already-authenticated users away from the registration page to their dashboard.
if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    // Look up the dashboard matching the active session role, defaulting to index.php.
    $redirectTarget = $roleDashboards[$_SESSION['role']] ?? 'index.php';
    // Send the Location header and terminate execution immediately.
    header('Location: ' . $redirectTarget);
    exit();
}

// Generate a cryptographically secure CSRF token once per session if one does not exist.
if (empty($_SESSION['csrf_token'])) {
    // Store 32 random bytes encoded as a 64-character hex string in the session.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Initialize an array to collect server-side validation error messages.
$errors = [];

// Initialize sticky form values so user input is preserved if validation fails.
$formData = [
    'full_name'     => '',
    'email'         => '',
    'role'          => 'visitor',
    'business_name' => '',
    'phone'         => '',
    'location'      => '',
    'description'   => '',
];

// Process the registration form only when submitted via HTTP POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Read the submitted CSRF token from POST data.
    $submittedToken = $_POST['csrf_token'] ?? '';

    // Verify the CSRF token in constant time to block cross-site request forgery attacks.
    if (!hash_equals($_SESSION['csrf_token'], (string) $submittedToken)) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    }

    // Collect and trim non-password inputs so sticky fields stay clean and accurate.
    $formData['full_name']     = trim($_POST['full_name'] ?? '');
    $formData['email']         = strtolower(trim($_POST['email'] ?? ''));
    $formData['role']          = trim($_POST['role'] ?? 'visitor');
    $formData['business_name'] = trim($_POST['business_name'] ?? '');
    $formData['phone']         = preg_replace('/\s+/', '', trim($_POST['phone'] ?? ''));
    $formData['location']      = trim($_POST['location'] ?? '');
    $formData['description']   = trim($_POST['description'] ?? '');

    // Read raw passwords without trimming so intentional leading/trailing spaces are respected.
    $password        = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // Validate full name presence and length (matches users.full_name VARCHAR(100)).
    if ($formData['full_name'] === '' || mb_strlen($formData['full_name']) < 2 || mb_strlen($formData['full_name']) > 100) {
        $errors[] = 'Full name must be between 2 and 100 characters.';
    }

    // Validate email format and maximum database column length (users.email VARCHAR(150)).
    if (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($formData['email']) > 150) {
        $errors[] = 'Please enter a valid email address (max 150 characters).';
    }

    // Enforce minimum 8-character password strength requirement.
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }

    // Ensure the password confirmation matches the password field.
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    // Block admin self-signup and only allow 'visitor' or 'provider' registration roles.
    if (!in_array($formData['role'], ['visitor', 'provider'], true)) {
        $errors[] = 'Invalid account role selected. Only Visitor or Provider registration is permitted.';
        // Reset sticky role back to a safe default so the form renders cleanly.
        $formData['role'] = 'visitor';
    }

    // Perform extra server-side checks when the user registers as a service provider.
    if ($formData['role'] === 'provider') {
        // Require a business name (providers.business_name VARCHAR(150) NOT NULL).
        if ($formData['business_name'] === '' || mb_strlen($formData['business_name']) > 150) {
            $errors[] = 'Business name is required for providers (max 150 characters).';
        }

        // Validate Kenyan phone format (2547XXXXXXXX or 07XXXXXXXX, plus 2541/01) with regex.
        if (!preg_match('/^(?:2547|07|2541|01)\d{8}$/', $formData['phone'])) {
            $errors[] = 'Please enter a valid Kenyan phone number (e.g., 0712345678 or 254712345678).';
        }

        // Enforce maximum length for provider location if provided (providers.location VARCHAR(150)).
        if (mb_strlen($formData['location']) > 150) {
            $errors[] = 'Location must not exceed 150 characters.';
        }
    }

    // Proceed with database checks and insertion only if all field validations passed.
    if (empty($errors)) {
        try {
            // Use a prepared statement to check if the email is already registered.
            $checkStmt = $pdo->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
            // Bind and execute the email lookup safely.
            $checkStmt->execute(['email' => $formData['email']]);

            // Reject registration if an account with that email already exists.
            if ($checkStmt->fetch()) {
                $errors[] = 'An account with that email address already exists.';
            } else {
                // Hash the password using PHP's secure default algorithm (bcrypt/argon2) before storage.
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                // Start a PDO transaction so users and providers are created atomically together.
                $pdo->beginTransaction();

                // Prepare the INSERT statement for the users table with parameter placeholders.
                $userStmt = $pdo->prepare(
                    'INSERT INTO users (full_name, email, password_hash, role, account_status)
                     VALUES (:full_name, :email, :password_hash, :role, :account_status)'
                );

                // Execute the users insert with active account status by default.
                $userStmt->execute([
                    'full_name'      => $formData['full_name'],
                    'email'          => $formData['email'],
                    'password_hash'  => $passwordHash,
                    'role'           => $formData['role'],
                    'account_status' => 'active',
                ]);

                // Retrieve the newly created user_id to link the provider profile if applicable.
                $newUserId = (int) $pdo->lastInsertId();

                // Insert a matching record into providers when registering as a provider.
                if ($formData['role'] === 'provider') {
                    // Prepare the INSERT statement for the providers table with pending verification.
                    $providerStmt = $pdo->prepare(
                        'INSERT INTO providers (user_id, business_name, description, phone, location, verification_status)
                         VALUES (:user_id, :business_name, :description, :phone, :location, :verification_status)'
                    );

                    // Execute the providers insert bound to the new user_id.
                    $providerStmt->execute([
                        'user_id'             => $newUserId,
                        'business_name'       => $formData['business_name'],
                        'description'         => $formData['description'] !== '' ? $formData['description'] : null,
                        'phone'               => $formData['phone'],
                        'location'            => $formData['location'] !== '' ? $formData['location'] : null,
                        'verification_status' => 'pending',
                    ]);
                }

                // Commit the transaction so both user and provider rows persist together.
                $pdo->commit();

                // Rotate the CSRF token after a successful state-changing registration POST.
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                // Store a one-time success flash message to display on the login page.
                $_SESSION['flash_success'] = 'Account created successfully! Please log in with your credentials.';

                // Redirect to login.php using the Post/Redirect/Get pattern to avoid duplicate submits.
                header('Location: login.php?registered=1');
                exit();
            }
        } catch (PDOException $ex) {
            // Roll back the transaction if any database write failed mid-way.
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Log the technical exception server-side without exposing internals to the user.
            error_log('Registration error: ' . $ex->getMessage());

            // Provide a specific message on unique constraint collision or a generic fallback.
            if ($ex->getCode() === '23000') {
                $errors[] = 'That email address is already registered.';
            } else {
                $errors[] = 'Unable to complete registration right now. Please try again later.';
            }
        }
    }
}

// Set the page title consumed by includes/header.php.
$pageTitle = 'Create Account';

// Load the shared HTML head, Bootstrap 5 CSS, and site stylesheet.
require_once __DIR__ . '/includes/header.php';

// Load the shared top navigation bar.
require_once __DIR__ . '/includes/navbar.php';
?>

<!-- Main container for the registration card. -->
<main class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card service-card shadow-sm p-4">
                <h1 class="section-title text-center mb-2">Create Your Account</h1>
                <p class="text-muted text-center mb-4">
                    Join KutusConnect as a Visitor or Service Provider
                </p>

                <?php if (!empty($errors)): ?>
                    <!-- Display server-side validation errors with every line safely escaped via e(). -->
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- Registration form validated both client-side (app.js) and server-side (PHP). -->
                <form id="registerForm" method="POST" action="register.php" novalidate>
                    <!-- Hidden CSRF token verified on form submission. -->
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <!-- Account role selector (only visitor or provider allowed). -->
                    <div class="mb-3">
                        <label for="role" class="form-label fw-semibold">Account Type</label>
                        <select name="role" id="role" class="form-select" required>
                            <option value="visitor" <?= $formData['role'] === 'visitor' ? 'selected' : '' ?>>
                                Visitor (Browse &amp; Book Services)
                            </option>
                            <option value="provider" <?= $formData['role'] === 'provider' ? 'selected' : '' ?>>
                                Service Provider (List &amp; Manage Services)
                            </option>
                        </select>
                    </div>

                    <!-- Sticky full name input. -->
                    <div class="mb-3">
                        <label for="full_name" class="form-label fw-semibold">Full Name</label>
                        <input
                            type="text"
                            name="full_name"
                            id="full_name"
                            class="form-control"
                            maxlength="100"
                            placeholder="e.g., Faith Mutitu"
                            value="<?= e($formData['full_name']) ?>"
                            required
                        >
                        <div class="invalid-feedback">Please enter your full name (at least 2 characters).</div>
                    </div>

                    <!-- Sticky email address input. -->
                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold">Email Address</label>
                        <input
                            type="email"
                            name="email"
                            id="email"
                            class="form-control"
                            maxlength="150"
                            placeholder="name@example.com"
                            value="<?= e($formData['email']) ?>"
                            required
                        >
                        <div class="invalid-feedback">Please enter a valid email address.</div>
                    </div>

                    <!-- Password input (intentionally never sticky for security). -->
                    <div class="mb-3">
                        <label for="password" class="form-label fw-semibold">Password</label>
                        <input
                            type="password"
                            name="password"
                            id="password"
                            class="form-control"
                            minlength="8"
                            placeholder="Minimum 8 characters"
                            required
                        >
                        <div class="invalid-feedback">Password must be at least 8 characters long.</div>
                    </div>

                    <!-- Confirm password input. -->
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label fw-semibold">Confirm Password</label>
                        <input
                            type="password"
                            name="confirm_password"
                            id="confirm_password"
                            class="form-control"
                            minlength="8"
                            placeholder="Re-enter your password"
                            required
                        >
                        <div class="invalid-feedback">Passwords must match.</div>
                    </div>

                    <!-- Provider-only fields dynamically toggled by assets/js/app.js based on #role. -->
                    <div
                        id="providerFields"
                        class="border rounded p-3 mb-3 bg-light <?= $formData['role'] === 'provider' ? '' : 'd-none' ?>"
                    >
                        <h6 class="fw-bold text-success mb-3">Service Provider Business Details</h6>

                        <!-- Sticky business name input. -->
                        <div class="mb-3">
                            <label for="business_name" class="form-label fw-semibold">Business Name</label>
                            <input
                                type="text"
                                name="business_name"
                                id="business_name"
                                class="form-control"
                                maxlength="150"
                                placeholder="e.g., Mt. Kenya Eco Lodge"
                                value="<?= e($formData['business_name']) ?>"
                                <?= $formData['role'] === 'provider' ? 'required' : '' ?>
                            >
                            <div class="invalid-feedback">Please enter your business name.</div>
                        </div>

                        <!-- Sticky Kenyan phone number input validated against 2547.../07... regex. -->
                        <div class="mb-3">
                            <label for="phone" class="form-label fw-semibold">Kenyan Phone Number</label>
                            <input
                                type="tel"
                                name="phone"
                                id="phone"
                                class="form-control"
                                maxlength="20"
                                placeholder="0712345678 or 254712345678"
                                value="<?= e($formData['phone']) ?>"
                                <?= $formData['role'] === 'provider' ? 'required' : '' ?>
                            >
                            <div class="invalid-feedback">
                                Enter a valid Kenyan phone number starting with 07 or 2547 (e.g., 0712345678).
                            </div>
                        </div>

                        <!-- Sticky provider location input. -->
                        <div class="mb-3">
                            <label for="location" class="form-label fw-semibold">Location</label>
                            <input
                                type="text"
                                name="location"
                                id="location"
                                class="form-control"
                                maxlength="150"
                                placeholder="e.g., Kutus Town, Kirinyaga"
                                value="<?= e($formData['location']) ?>"
                            >
                        </div>

                        <!-- Sticky provider description input. -->
                        <div class="mb-0">
                            <label for="description" class="form-label fw-semibold">Business Description</label>
                            <textarea
                                name="description"
                                id="description"
                                class="form-control"
                                rows="3"
                                placeholder="Briefly describe the services you offer..."
                            ><?= e($formData['description']) ?></textarea>
                        </div>
                    </div>

                    <!-- Submit button styled with the Mt. Kenya gold palette from style.css. -->
                    <button type="submit" class="btn btn-warning w-100 py-2">
                        Create Account
                    </button>
                </form>

                <!-- Link to login page for existing users. -->
                <p class="text-center mt-4 mb-0">
                    Already have an account?
                    <a href="login.php" class="fw-semibold text-success text-decoration-none">Log in here</a>
                </p>
            </div>
        </div>
    </div>
</main>

<!-- Load client-side validation and provider toggle script. -->
<script src="assets/js/app.js"></script>

<?php
// Load the shared footer and Bootstrap bundle script.
require_once __DIR__ . '/includes/footer.php';
?>
