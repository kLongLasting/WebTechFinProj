<?php
// Database connection using credentials from the project-root .env file.
require_once __DIR__ . '/env.php';

function db_config_error(string $logMessage, string $clientMessage): never
{
    error_log('DB: ' . $logMessage);

    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');

    echo json_encode([
        "success" => false,
        "message" => $clientMessage
    ]);

    exit;
}

// Load database configuration.
$dbHost = (string) env('DB_HOST', '127.0.0.1');
$dbPort = (int) env('DB_PORT', '8889');
$dbUser = (string) env('DB_USER', 'root');
$dbPass = (string) env('DB_PASS', 'root');
$dbName = (string) env('DB_NAME', '312team-mulong-mid');

// Check required configuration.
if ($dbHost === '' || $dbUser === '' || $dbName === '' || $dbPort <= 0) {
    db_config_error(
        'Missing or invalid database configuration in .env.',
        'Database is not configured. Check your project-root .env file.'
    );
}

try {
    $conn = new mysqli(
        $dbHost,
        $dbUser,
        $dbPass,
        $dbName,
        $dbPort
    );
} catch (Throwable $e) {
    db_config_error(
        'Connection failed: ' . $e->getMessage(),
        'Database connection failed. Check the DB_* values in .env.'
    );
}

if ($conn->connect_error) {
    db_config_error(
        'Connection failed: ' . $conn->connect_error,
        'Database connection failed. Check the DB_* values in .env.'
    );
}

$conn->set_charset("utf8mb4");
