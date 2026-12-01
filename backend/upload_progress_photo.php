<?php
session_start();

header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . '/db.php';

// Check login
if (empty($_SESSION['logged_in']) || empty($_SESSION['member_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Please log in first.']);
    exit;
}

$member_id = (int) $_SESSION['member_id'];

// Check uploaded file
if (!isset($_FILES['photo'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please select a photo.']);
    exit;
}

$file = $_FILES['photo'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Photo upload failed.']);
    exit;
}

// Maximum file size: 5MB
$maxSize = 5 * 1024 * 1024;

if ($file['size'] > $maxSize) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Photo must not exceed 5MB.']);
    exit;
}

// Validate actual image MIME type
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file['tmp_name']);

$allowedTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp'
];

if (!isset($allowedTypes[$mime])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Only JPG, PNG, and WEBP photos are allowed.'
    ]);
    exit;
}

// Get description
$description = trim($_POST['description'] ?? '');

if (strlen($description) > 300) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Description must not exceed 300 characters.'
    ]);
    exit;
}

// Create private storage directory
$uploadDir = dirname(__DIR__) . '/storage/progress_photos/';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0750, true);
}

// Generate a unique filename
$fileName = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mime];

$targetPath = $uploadDir . $fileName;

if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to save photo.'
    ]);
    exit;
}

// Save photo information in MySQL
$stmt = $conn->prepare("
    INSERT INTO progress_photos
    (member_id, file_name, description)
    VALUES (?, ?, ?)
");

if (!$stmt) {
    unlink($targetPath);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error.']);
    exit;
}

$stmt->bind_param("iss", $member_id, $fileName, $description);

if ($stmt->execute()) {
    echo json_encode([
        'success' => true,
        'message' => 'Fitness journey photo uploaded successfully!'
    ]);
} else {
    unlink($targetPath);
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to save photo information.'
    ]);
}

$stmt->close();
?>
