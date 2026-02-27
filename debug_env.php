<?php
// Debug script for production environment
// Upload this file to your live server (e.g., as debug_env.php) and access it via browser

require_once __DIR__ . '/index.php'; // Load CodeIgniter bootstrap to get environment

echo "<h1>Environment Debugger</h1>";
echo "Current Environment: " . ENVIRONMENT . "<br>";
echo "<h2>Database Config Variables</h2>";
echo "getenv('DB_HOSTNAME'): " . getenv('DB_HOSTNAME') . "<br>";
echo "\$_ENV['DB_HOSTNAME']: " . (isset($_ENV['DB_HOSTNAME']) ? $_ENV['DB_HOSTNAME'] : 'NOT SET') . "<br>";
echo "\$_SERVER['DB_HOSTNAME']: " . (isset($_SERVER['DB_HOSTNAME']) ? $_SERVER['DB_HOSTNAME'] : 'NOT SET') . "<br>";

echo "<h2>Redis Config Variables</h2>";
echo "getenv('REDIS_HOST'): " . getenv('REDIS_HOST') . "<br>";

echo "<h2>File Checks</h2>";
echo ".env file exists: " . (file_exists(__DIR__ . '/.env') ? 'YES' : 'NO') . "<br>";
echo "vendor/autoload.php exists: " . (file_exists(__DIR__ . '/vendor/autoload.php') ? 'YES' : 'NO') . "<br>";

if (class_exists('Dotenv\Dotenv')) {
    echo "Dotenv class loaded: YES<br>";
} else {
    echo "Dotenv class loaded: NO<br>";
}

echo "<h2>PHP Info</h2>";
echo "Variables Order: " . ini_get('variables_order') . "<br>";
