<?php

$projectRoot = dirname(__DIR__);
$publicRoot = $projectRoot . '/public';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Serve the embeddable widget.
if ($path === '/widget/gymtrack-widget.js') {
    $file = $projectRoot . '/widget/gymtrack-widget.js';

    if (is_file($file)) {
        header('Content-Type: application/javascript; charset=utf-8');
        readfile($file);
        return true;
    }

    http_response_code(404);
    echo 'Widget file not found.';
    return true;
}

// Route GymTrack API requests.
if ($path === '/api/items' || preg_match('#^/api/items/\d+$#', $path)) {
    require $projectRoot . '/backend/api_items.php';
    return true;
}

// Route GymTrack membership pricing requests.
if ($path === '/api/pricing' || $path === '/api/pricing/') {
    require $projectRoot . '/backend/api_pricing.php';
    return true;
}

// Route existing backend PHP files.
if (str_starts_with($path, '/backend/')) {
    $file = $projectRoot . $path;

    if (is_file($file) && str_ends_with($file, '.php')) {
        require $file;
        return true;
    }

    http_response_code(404);
    echo 'Backend file not found.';
    return true;
}

// Serve frontend files.
if ($path === '/') {
    $path = '/index.html';
}

$file = $publicRoot . $path;

if (is_file($file)) {
    return false;
}

http_response_code(404);
echo 'Page not found.';
