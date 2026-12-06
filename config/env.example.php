<?php
// config/env.example.php — Copy this file to config/env.php on InfinityFree or Azure VM.
// Do NOT commit config/env.php to GitHub (.gitignore ignores it to keep credentials safe).

return [
    // InfinityFree example: 'sql123.infinityfree.com' | Azure/XAMPP: 'localhost'
    'DB_HOST' => 'localhost',
    // InfinityFree example: 'if0_12345678_kutusconnect' | Azure/XAMPP: 'kutusconnect_db'
    'DB_NAME' => 'kutusconnect_db',
    // InfinityFree example: 'if0_12345678' | Azure: 'kutus_app' | XAMPP: 'root'
    'DB_USER' => 'root',
    // Hosting MySQL password (leave '' only for local XAMPP root)
    'DB_PASS' => '',
    // Leave empty '' to auto-detect, or set explicitly e.g. 'https://kutusconnect.infinityfreeapp.com'
    'APP_BASE_URL' => '',
    // Optional Safaricom Daraja Sandbox credentials
    'DARAJA_ENV' => 'sandbox',
    'DARAJA_CONSUMER_KEY' => '',
    'DARAJA_CONSUMER_SECRET' => '',
    'DARAJA_SHORTCODE' => '174379',
    'DARAJA_PASSKEY' => '',
    'DARAJA_CALLBACK_URL' => '',
];
