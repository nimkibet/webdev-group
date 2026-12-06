<?php
// ============================================================================
// config/db_connect.php — Centralized PDO Connection, BASE_URL & Daraja Config
// ============================================================================

// Ensure Kenyan East Africa Time (UTC+3) for Daraja STK timestamps and receipts.
date_default_timezone_set('Africa/Nairobi');

// 1. LOAD OPTIONAL LOCAL/HOSTING CONFIG OVERRIDES (config/env.php) + ENV HELPER
$envOverrides = [];
$envFilePath = __DIR__ . '/env.php';
if (is_file($envFilePath)) {
    $loadedEnv = require $envFilePath;
    if (is_array($loadedEnv)) {
        $envOverrides = $loadedEnv;
    }
}

if (!function_exists('env_value')) {
    // Retrieve value from config/env.php, then server environment, otherwise return $default.
    function env_value(string $key, string $default = ''): string
    {
        global $envOverrides;
        if (isset($envOverrides[$key]) && $envOverrides[$key] !== '') {
            return (string) $envOverrides[$key];
        }
        $value = getenv($key);
        return ($value !== false && $value !== '') ? $value : $default;
    }
}

// 2. AUTO-DETECT PROJECT BASE_URL (Works on XAMPP subfolders, junctions, and live root /)
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
// Read HTTP host header (falls back to 'localhost' when running via PHP CLI).
$hostName = $_SERVER['HTTP_HOST'] ?? 'localhost';
// Resolve physical project root and web server document root to detect subfolder path.
$projectRoot = realpath(__DIR__ . '/..') ?: '';
$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
$basePath = '';

// Compute relative web subfolder only when project sits directly inside DOCUMENT_ROOT.
if ($projectRoot !== '' && $documentRoot !== '' && str_starts_with(strtolower($projectRoot), strtolower($documentRoot))) {
    $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($projectRoot, strlen($documentRoot)));
    $relative = '/' . trim($relative, '/');
    $basePath = ($relative === '/') ? '' : $relative;
} elseif (stripos($hostName, 'localhost') !== false || str_starts_with($hostName, '127.0.0.1')) {
    // Fallback for Windows XAMPP directory junctions where realpath() points outside htdocs.
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $folderName = basename(dirname(__DIR__));
    if ($folderName !== '' && str_contains($scriptName, '/' . $folderName . '/')) {
        $basePath = '/' . $folderName;
    }
}

// Allow explicit override via APP_BASE_URL env var; otherwise use computed scheme + host + path.
if (!defined('BASE_URL')) {
    define('BASE_URL', env_value('APP_BASE_URL', $scheme . '://' . $hostName . $basePath));
}

// 3. DATABASE CONFIGURATION (Supports XAMPP defaults locally & env vars on InfinityFree/Azure)
$host = env_value('DB_HOST', 'localhost');
$dbname = env_value('DB_NAME', 'kutusconnect_db');
$username = env_value('DB_USER', 'root');
$password = env_value('DB_PASS', '');

// 4. SAFARICOM M-PESA DARAJA CONFIGURATION (Sandbox defaults or environment variables)
if (!defined('DARAJA_ENV')) {
    define('DARAJA_ENV', env_value('DARAJA_ENV', 'sandbox'));
}
if (!defined('DARAJA_CONSUMER_KEY')) {
    define('DARAJA_CONSUMER_KEY', env_value('DARAJA_CONSUMER_KEY'));
}
if (!defined('DARAJA_CONSUMER_SECRET')) {
    define('DARAJA_CONSUMER_SECRET', env_value('DARAJA_CONSUMER_SECRET'));
}
if (!defined('DARAJA_SHORTCODE')) {
    define('DARAJA_SHORTCODE', env_value('DARAJA_SHORTCODE', '174379'));
}
if (!defined('DARAJA_PASSKEY')) {
    // Fall back to Safaricom's public Sandbox Lipa Na M-Pesa test passkey when in sandbox mode.
    $defaultSandboxPasskey = (DARAJA_ENV === 'sandbox')
        ? 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919'
        : '';
    define('DARAJA_PASSKEY', env_value('DARAJA_PASSKEY', $defaultSandboxPasskey));
}
if (!defined('DARAJA_CALLBACK_URL')) {
    define('DARAJA_CALLBACK_URL', env_value('DARAJA_CALLBACK_URL', BASE_URL . '/mpesa/mpesa_callback.php'));
}

// 5. OPEN CENTRALIZED PDO MYSQL CONNECTION
try {
    // Connect to MySQL using utf8mb4 so emojis and special characters are preserved.
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    // Throw PDOException on SQL errors so callers can catch and handle failures safely.
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Return associative arrays by default (e.g., $row['title']).
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // Disable emulated prepares so MySQL executes native prepared statements (SQLi defense).
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
} catch (PDOException $e) {
    // Log technical details server-side and display a safe generic message to visitors.
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    die('Database connection failed. Please try again later.');
}
