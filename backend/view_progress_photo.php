<?php
session_start();

require_once __DIR__ . '/db.php';

if (empty($_SESSION['logged_in']) || empty($_SESSION['member_id'])) {
    http_response_code(401);
    exit('Unauthorized.');
}

$member_id = (int) $_SESSION['member_id'];
$photo_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$photo_id || $photo_id < 1) {
    http_response_code(400);
    exit('Invalid photo.');
}

$stmt = $conn->prepare("
    SELECT file_name
    FROM progress_photos
    WHERE photo_id = ? AND member_id = ?
");

$stmt->bind_param("ii", $photo_id, $member_id);
$stmt->execute();

$result = $stmt->get_result();
$photo = $result->fetch_assoc();

$stmt->close();

if (!$photo) {
    http_response_code(404);
    exit('Photo not found.');
}

$filename = basename($photo['file_name']);

$path = dirname(__DIR__) . '/storage/progress_photos/' . $filename;

if (!is_file($path)) {
    http_response_code(404);
    exit('Image file not found.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($path);

if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(415);
    exit('Invalid image type.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');

readfile($path);
exit;
?>
