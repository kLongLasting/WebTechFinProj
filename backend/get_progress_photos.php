<?php
session_start();

header('Content-Type: application/json');

require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
    exit;
}

$user_id = (int) $_SESSION['user_id'];

$stmt = $conn->prepare("
    SELECT photo_id, description, upload_date
    FROM progress_photos
    WHERE user_id = ?
    ORDER BY upload_date DESC
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

$photos = [];

while ($row = $result->fetch_assoc()) {
    $photos[] = $row;
}

echo json_encode([
    'success' => true,
    'photos' => $photos
]);

$stmt->close();
?>
