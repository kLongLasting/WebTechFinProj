
<?php
session_start();

header('Content-Type: application/json');

require_once __DIR__ . '/db.php';

if (empty($_SESSION['logged_in']) || empty($_SESSION['member_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
    exit;
}

$member_id = (int) $_SESSION['member_id'];

$data = json_decode(file_get_contents('php://input'), true);
$photo_id = filter_var($data['photo_id'] ?? null, FILTER_VALIDATE_INT);

if (!$photo_id || $photo_id < 1) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid photo ID.']);
    exit;
}

// Find only the current user's photo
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
    echo json_encode(['success' => false, 'message' => 'Photo not found.']);
    exit;
}

// Delete database record
$stmt = $conn->prepare("
    DELETE FROM progress_photos
    WHERE photo_id = ? AND member_id = ?
");

$stmt->bind_param("ii", $photo_id, $member_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to delete photo.']);
    exit;
}

$stmt->close();

// Delete actual image file
$path = dirname(__DIR__) . '/storage/progress_photos/' . $photo['file_name'];

if (is_file($path)) {
    unlink($path);
}

echo json_encode([
    'success' => true,
    'message' => 'Photo deleted successfully.'
]);
?>
