<?php
// ============================================================================
// includes/auth_guard.php — Persistent Session, Cart Cookie, XSS, CSRF & RBAC
// ============================================================================

// Keep server-side session data alive for 7 days so users can close and resume seamlessly.
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string) (7 * 24 * 60 * 60));
    // Restrict session cookie from JavaScript access (httponly) and cross-site forgery (Lax).
    session_set_cookie_params([
        'lifetime' => 7 * 24 * 60 * 60,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Restore itinerary cart from browser backup cookie if session cart is empty (survives restarts).
if ((empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) && !empty($_COOKIE['kutus_cart_backup'])) {
    $decodedCart = json_decode((string) $_COOKIE['kutus_cart_backup'], true);
    if (is_array($decodedCart)) {
        $_SESSION['cart'] = $decodedCart;
    }
}

// Helper to persist $_SESSION['cart'] into a 7-day browser cookie alongside the session.
if (!function_exists('sync_cart_cookie')) {
    function sync_cart_cookie(): void
    {
        $cartData = $_SESSION['cart'] ?? [];
        setcookie('kutus_cart_backup', json_encode($cartData), [
            'expires'  => time() + (7 * 24 * 60 * 60),
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

// Safely escape any dynamic value before displaying it in HTML to prevent XSS attacks.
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

// Redirect unauthenticated users to login.php and remember where they wanted to return.
if (!function_exists('requireLogin')) {
    function requireLogin(): void
    {
        if (empty($_SESSION['user_id'])) {
            // Save the requested URI so login.php can resume right where the user left off.
            if (!empty($_SERVER['REQUEST_URI']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
                $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
            }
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
