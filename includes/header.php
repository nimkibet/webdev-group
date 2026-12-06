<?php
// Load database connection (defines BASE_URL) and auth/session helpers in one place.
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/auth_guard.php';

// Set the default page title if a page has not provided one.
$pageTitle = $pageTitle ?? 'KutusConnect';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- Set the character encoding to UTF-8. -->
    <meta charset="UTF-8">

    <!-- Make the website responsive on phones and computers. -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- Display the current page title safely escaped against XSS. -->
    <title><?= e($pageTitle) ?> | KutusConnect</title>

    <!-- Load Bootstrap 5 CSS from its official CDN. -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Load the website's custom stylesheet using BASE_URL so subfolders work. -->
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css">
</head>
<body class="d-flex flex-column min-vh-100">
