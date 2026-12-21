<?php
// Database connection.
// Settings are read from config/db_config.php (create it on each machine: your PC and the web host).
// If that file does not exist, these Laragon defaults are used.
$dbConfig = [
    'host'     => 'localhost',
    'user'     => 'root',
    'password' => '',
    'database' => 'kokotrack_new',
];

$dbConfigFile = __DIR__ . '/config/db_config.php';
if (is_file($dbConfigFile)) {
    $override = require $dbConfigFile;
    if (is_array($override)) {
        $dbConfig = array_merge($dbConfig, $override);
    }
}

// Some pages switch mysqli to exception mode, so catch that too and never show the real error to visitors
try {
    $conn = new mysqli($dbConfig['host'], $dbConfig['user'], $dbConfig['password'], $dbConfig['database']);
} catch (mysqli_sql_exception $e) {
    $conn = null;
}

if (!$conn || $conn->connect_error) {
    http_response_code(500);
    die("Database connection failed. Please try again later.");
}

$conn->set_charset('utf8mb4');
?>