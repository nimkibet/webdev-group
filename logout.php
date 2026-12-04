<?php
// Load the authentication guard so the active session is initialized before clearing it.
require_once __DIR__ . '/includes/auth_guard.php';

// Clear every session variable from memory so no user identity or cart/CSRF state remains.
$_SESSION = [];

// Expire the session cookie in the browser if PHP is storing the session ID in cookies.
if (ini_get('session.use_cookies')) {
    // Retrieve the current session cookie parameters (path, domain, secure, httponly) so deletion matches exactly.
    $cookieParams = session_get_cookie_params();

    // Overwrite the session cookie with an empty value and a past expiration timestamp.
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $cookieParams['path'],
        $cookieParams['domain'],
        $cookieParams['secure'],
        $cookieParams['httponly']
    );
}

// Destroy the server-side session storage file completely.
session_destroy();

// Redirect the logged-out visitor back to login.php with a status query parameter.
header('Location: login.php?logged_out=1');

// Stop script execution immediately after sending the redirect header.
exit();
