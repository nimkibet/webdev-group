
<?php

// Start the session only if it has not already started.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Safely escape output before displaying it in HTML.
if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

// Format amounts in Kenyan shillings.
if (!function_exists('format_kes')) {
    function format_kes($amount) {
        return 'KSh ' . number_format((float) $amount, 2);
    }
}

// Generate or retrieve a CSRF token.
if (!function_exists('csrf_token')) {
    function csrf_token() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

// Verify a submitted CSRF token.
if (!function_exists('verify_csrf')) {
    function verify_csrf() {
        $submittedToken = $_POST['csrf_token'] ?? '';

        if (
            empty($_SESSION['csrf_token']) ||
            !is_string($submittedToken) ||
            !hash_equals($_SESSION['csrf_token'], $submittedToken)
        ) {
            http_response_code(403);
            exit('Invalid security token. Please refresh the page and try again.');
        }

        return true;
    }
}

// Redirect to the login page if the user is not logged in.
if (!function_exists('requireLogin')) {
    function requireLogin() {
        if (empty($_SESSION['user_id'])) {
            $baseUrl = defined('BASE_URL') ? BASE_URL : '';

            header('Location: ' . rtrim($baseUrl, '/') . '/login.php');
            exit();
        }
    }
}

// Check whether the logged-in user has the required role.
if (!function_exists('requireRole')) {
    function requireRole($allowedRoles) {
        requireLogin();

        if (!is_array($allowedRoles)) {
            $allowedRoles = [$allowedRoles];
        }

        $userRole = $_SESSION['role'] ?? '';

        if (!in_array($userRole, $allowedRoles, true)) {
            http_response_code(403);
            exit('Access denied. You do not have permission to view this page.');
        }
    }
}
