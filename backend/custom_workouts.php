<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Only POST requests are allowed.'
    ]);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid JSON data.'
    ]);
    exit;
}

$memberId = filter_var(
    $data['member_id'] ?? null,
    FILTER_VALIDATE_INT
);
$name = trim($data['name'] ?? '');
$type = trim($data['type'] ?? 'strength');
$duration = filter_var(
    $data['duration'] ?? null,
    FILTER_VALIDATE_INT
);
$intensity = $data['intensity'] ?? null;
$kcal = filter_var(
    $data['kcal'] ?? 0,
    FILTER_VALIDATE_INT
);
$exercises = $data['exercises'] ?? [];

if (
    !$memberId ||
    $name === '' ||
    strlen($name) > 100 ||
    $type === '' ||
    strlen($type) > 30 ||
    $duration === false ||
    $duration < 1 ||
    $duration > 180 ||
    $kcal === false ||
    $kcal < 0 ||
    !is_array($exercises) ||
    !in_array($intensity, ['low', 'medium', 'high'], true)
) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please check the member, name, type, duration, intensity, and exercises.'
    ]);
    exit;
}

$memberCheck = $conn->prepare(
    'SELECT member_id FROM members WHERE member_id = ?'
);
$memberCheck->bind_param('i', $memberId);
$memberCheck->execute();
$memberCheck->store_result();

if ($memberCheck->num_rows === 0) {
    $memberCheck->close();
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Member not found.'
    ]);
    exit;
}
$memberCheck->close();

$exercisesJson = json_encode($exercises);

$stmt = $conn->prepare(
    'INSERT INTO custom_workouts
    (member_id, name, type, duration, intensity, kcal, exercises)
    VALUES (?, ?, ?, ?, ?, ?, ?)'
);

$stmt->bind_param(
    'issisis',
    $memberId,
    $name,
    $type,
    $duration,
    $intensity,
    $kcal,
    $exercisesJson
);

if ($stmt->execute()) {
    echo json_encode([
        'success' => true,
        'message' => 'Custom workout saved successfully.',
        'workout' => [
            'custom_workout_id' => $stmt->insert_id,
            'member_id' => $memberId,
            'name' => $name,
            'type' => $type,
            'duration' => $duration,
            'intensity' => $intensity,
            'kcal' => $kcal,
            'exercises' => $exercises
        ]
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database insert failed.'
    ]);
}

$stmt->close();
$conn->close();
?>
