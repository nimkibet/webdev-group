<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check whether the user is logged in
function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: ../login.php");
        exit();
    }
}

// Check whether the logged-in user has the required role
function requireRole($allowedRoles) {
    requireLogin();

    if (!in_array($_SESSION['role'], $allowedRoles, true)) {
        http_response_code(403);
        exit("Access denied. You do not have permission to view this page.");
    }
}