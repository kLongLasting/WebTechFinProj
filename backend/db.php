<?php
// Database connection. Credentials come from the .env file (see .env.example),
// never from this source code.
require_once __DIR__ . '/env.php';

function db_config_error(string $logMessage, string $clientMessage): never
{
    error_log('DB: ' . $logMessage);
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(["success" => false, "message" => $clientMessage]);
    exit;
}

$dbHost = (string) env('DB_HOST', 'localhost');
$dbUser = (string) env('DB_USER', '');
$dbPass = (string) env('DB_PASS', '');
$dbName = (string) env('DB_NAME', '312team-mulong-mid');

if ($dbUser === '' || $dbName === '') {
    db_config_error(
        'DB_USER or DB_NAME is missing. Copy .env.example to .env and fill in the DB_* values.',
        'Database is not configured. Copy .env.example to .env and fill in the DB_* values.'
    );
}

try {
    $conn = new mysqli($dbHost, $dbUser, $dbPass, $dbName);
} catch (Throwable $e) {
    db_config_error('Connection failed: ' . $e->getMessage(), 'Database connection failed. Check the DB_* values in .env.');
}

if ($conn->connect_error) {
    db_config_error('Connection failed: ' . $conn->connect_error, 'Database connection failed. Check the DB_* values in .env.');
}

$conn->set_charset("utf8mb4");
