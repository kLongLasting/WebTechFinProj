<?php
require_once __DIR__ . '/env.php';

$envPath = dirname(__DIR__) . '/.env';

header('Content-Type: application/json; charset=UTF-8');

echo json_encode([
    'env_file_path' => $envPath,
    'env_file_exists' => is_file($envPath),
    'env_file_readable' => is_readable($envPath),
    'DB_HOST_loaded' => env('DB_HOST') !== null && env('DB_HOST') !== '',
    'DB_PORT_loaded' => env('DB_PORT') !== null && env('DB_PORT') !== '',
    'DB_NAME_loaded' => env('DB_NAME') !== null && env('DB_NAME') !== '',
    'DB_USER_loaded' => env('DB_USER') !== null && env('DB_USER') !== '',
    'DB_PASS_loaded' => env('DB_PASS') !== null
], JSON_PRETTY_PRINT);
