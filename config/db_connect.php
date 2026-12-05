
<?php

// ==========================================
// 1. PROJECT BASE URL
// ==========================================

$projectRoot = realpath(__DIR__ . "/..");
$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');

$baseUrl = '';

if ($projectRoot && $documentRoot) {
    $relativePath = str_replace(
        DIRECTORY_SEPARATOR,
        '/',
        substr($projectRoot, strlen($documentRoot))
    );

    $relativePath = '/' . trim($relativePath, '/');
    $baseUrl = rtrim($relativePath, '/');
}

$scheme = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    ? 'https'
    : 'http'
);

$hostName = $_SERVER['HTTP_HOST'] ?? 'localhost';

if (!defined('BASE_URL')) {
    define('BASE_URL', $scheme . '://' . $hostName . $baseUrl);
}


// ==========================================
// 2. ENVIRONMENT CONFIGURATION
// ==========================================

if (!function_exists('env_value')) {
    function env_value($key, $default = '')
    {
        $value = getenv($key);

        return ($value !== false && $value !== '')
            ? $value
            : $default;
    }
}


// ==========================================
// 3. DATABASE CONFIGURATION
// ==========================================

$host = env_value('DB_HOST', 'localhost');
$dbname = env_value('DB_NAME', 'kutusconnect_db');
$username = env_value('DB_USER', 'root');
$password = env_value('DB_PASS', '');


// ==========================================
// 4. MPESA DARAJA CONFIGURATION
// ==========================================

if (!defined('DARAJA_CONSUMER_KEY')) {
    define('DARAJA_CONSUMER_KEY', env_value('DARAJA_CONSUMER_KEY'));
}

if (!defined('DARAJA_CONSUMER_SECRET')) {
    define('DARAJA_CONSUMER_SECRET', env_value('DARAJA_CONSUMER_SECRET'));
}

if (!defined('DARAJA_SHORTCODE')) {
    define('DARAJA_SHORTCODE', env_value('DARAJA_SHORTCODE'));
}

if (!defined('DARAJA_PASSKEY')) {
    define('DARAJA_PASSKEY', env_value('DARAJA_PASSKEY'));
}

if (!defined('DARAJA_CALLBACK_URL')) {
    define(
        'DARAJA_CALLBACK_URL',
        env_value('DARAJA_CALLBACK_URL')
    );
}


// ==========================================
// 5. DATABASE CONNECTION USING PDO
// ==========================================

try {

    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $pdo->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

    $pdo->setAttribute(
        PDO::ATTR_EMULATE_PREPARES,
        false
    );

} catch (PDOException $e) {

    error_log(
        "Database connection failed: " . $e->getMessage()
    );

    http_response_code(500);

    die("Database connection failed. Please try again later.");
}
