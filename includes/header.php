
<?php
// Load the authentication guard to access session and security functions.
require_once __DIR__ . '/auth_guard.php';

// Set the default page title if a page has not provided one.
$pageTitle = $pageTitle ?? 'KutusConnect';

// Get the current user's role from the session.
$userRole = $_SESSION['role'] ?? null;

// Count items in the shopping cart if a cart exists.
$cartCount = isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <!-- Set the character encoding to support different characters. -->
    <meta charset="UTF-8">

    <!-- Make the website responsive on phones and computers. -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- Display the current page title in the browser tab. -->
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?> | KutusConnect</title>

    <!-- Load Bootstrap 5 CSS from its official CDN. -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Load the website's custom stylesheet. -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>
