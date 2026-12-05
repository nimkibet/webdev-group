<?php
// ============================================================================
// includes/auth_guard.php — Session Security, XSS, CSRF & RBAC Helpers
// ============================================================================

// Start the PHP session with secure cookie flags if no session is active yet.
if (session_status() === PHP_SESSION_NONE) {
    // Restrict session cookie from JavaScript access (httponly) and cross-site forgery (Lax).
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Safely escape any dynamic value before printing inside HTML to prevent XSS attacks.
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

// Format numeric monetary values cleanly in Kenyan Shillings (e.g., KES 2,500.00).
if (!function_exists('format_kes')) {
    function format_kes($amount): string
    {
        return 'KES ' . number_format((float) $amount, 2);
    }
}

// Generate once per session and return the active 64-character CSRF token.
if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

// Validate a submitted CSRF token against the session token in constant time.
// Returns true on match and false on mismatch so callers can show flash errors cleanly.
if (!function_exists('verify_csrf')) {
    function verify_csrf(?string $submittedToken = null): bool
    {
        $token = $submittedToken ?? ($_POST['csrf_token'] ?? '');
        if (empty($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

// Redirect unauthenticated users to login.php using BASE_URL so subfolder pages never 404.
if (!function_exists('requireLogin')) {
    function requireLogin(): void
    {
        if (empty($_SESSION['user_id'])) {
            $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
            header('Location: ' . $baseUrl . '/login.php');
            exit();
        }
    }
}

// Enforce Role-Based Access Control (RBAC) for visitor, provider, and admin pages.
if (!function_exists('requireRole')) {
    function requireRole($allowedRoles): void
    {
        // Ensure user is logged in first.
        requireLogin();

        // Normalize a single string role into an array for uniform checking.
        if (!is_array($allowedRoles)) {
            $allowedRoles = [$allowedRoles];
        }

        $userRole = $_SESSION['role'] ?? '';
        // Reject with HTTP 403 Forbidden if the user's role is not in the allowed list.
        if (!in_array($userRole, $allowedRoles, true)) {
            http_response_code(403);
            exit('Access denied. You do not have permission to view this page.');
        }
    }
}
