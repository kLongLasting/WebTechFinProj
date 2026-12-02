<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/session.php';
start_secure_session();

require_once __DIR__ . '/db.php';

// Return a JSON response.
function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Verify that the member is logged in.
$memberId = filter_var(
    $_SESSION['member_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (
    empty($_SESSION['logged_in']) ||
    !$memberId ||
    $memberId < 1
) {
    respond(401, [
        'success' => false,
        'message' => 'Please log in first.'
    ]);
}

// Release the session lock after retrieving the member ID.
session_write_close();

$method = $_SERVER['REQUEST_METHOD'];

// Validate supported HTTP methods.
if (!in_array($method, ['GET', 'POST', 'PUT', 'DELETE'], true)) {
    header('Allow: GET, POST, PUT, DELETE');

    respond(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

// Convert database records into the expected JSON format.
function formatWorkout(array $row): array
{
    $row['custom_workout_id'] = (int) $row['custom_workout_id'];
    $row['member_id'] = (int) $row['member_id'];
    $row['duration'] = (int) $row['duration'];
    $row['kcal'] = (int) $row['kcal'];

    $exercises = json_decode($row['exercises'] ?? '[]', true);

    $row['exercises'] = is_array($exercises)
        ? $exercises
        : [];

    return $row;
}

// Retrieve one workout belonging to the authenticated member.
function findWorkout(
    mysqli $conn,
    int $workoutId,
    int $memberId
): ?array {
    $stmt = $conn->prepare(
        'SELECT *
         FROM custom_workouts
         WHERE custom_workout_id = ?
         AND member_id = ?'
    );

    $stmt->bind_param('ii', $workoutId, $memberId);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $row ? formatWorkout($row) : null;
}

// Validate and prepare workout information.
function validateWorkout(array $data): array
{
    $name = is_string($data['name'] ?? null)
        ? trim($data['name'])
        : '';

    $type = is_string($data['type'] ?? null)
        ? trim($data['type'])
        : 'strength';

    $duration = filter_var(
        $data['duration'] ?? null,
        FILTER_VALIDATE_INT
    );

    $intensity = $data['intensity'] ?? '';
    $exercises = $data['exercises'] ?? [];

    $allowedTypes = [
        'strength',
        'hiit',
        'yoga',
        'cardio'
    ];

    $intensityRates = [
        'low' => 5,
        'medium' => 8,
        'high' => 12
    ];

    if (
        $name === '' ||
        strlen($name) > 100 ||
        !in_array($type, $allowedTypes, true) ||
        $duration === false ||
        $duration < 1 ||
        $duration > 180 ||
        !is_string($intensity) ||
        !isset($intensityRates[$intensity]) ||
        !is_array($exercises) ||
        !array_is_list($exercises)
    ) {
        respond(400, [
            'success' => false,
            'message' => 'Please check the workout name, type, duration, intensity, and exercises.'
        ]);
    }

    // Calculate calories on the server.
    $kcal = $duration * $intensityRates[$intensity];

    $exercisesJson = json_encode($exercises);

    if ($exercisesJson === false) {
        respond(400, [
            'success' => false,
            'message' => 'Invalid exercise data.'
        ]);
    }

    return [
        'name' => $name,
        'type' => $type,
        'duration' => $duration,
        'intensity' => $intensity,
        'kcal' => $kcal,
        'exercises' => $exercisesJson
    ];
}

try {

    // ==========================================
    // READ: Retrieve all custom workouts
    // ==========================================

    if ($method === 'GET') {

        $stmt = $conn->prepare(
            'SELECT *
             FROM custom_workouts
             WHERE member_id = ?
             ORDER BY created_at DESC,
                      custom_workout_id DESC'
        );

        $stmt->bind_param('i', $memberId);
        $stmt->execute();

        $result = $stmt->get_result();
        $workouts = [];

        while ($row = $result->fetch_assoc()) {
            $workouts[] = formatWorkout($row);
        }

        $stmt->close();

        respond(200, [
            'success' => true,
            'workouts' => $workouts
        ]);
    }

    // Retrieve JSON data for CREATE and UPDATE.
    if ($method === 'POST' || $method === 'PUT') {

        $data = json_decode(
            file_get_contents('php://input'),
            true
        );

        if (!is_array($data)) {
            respond(400, [
                'success' => false,
                'message' => 'Invalid JSON data.'
            ]);
        }

        $workout = validateWorkout($data);

        $name = $workout['name'];
        $type = $workout['type'];
        $duration = $workout['duration'];
        $intensity = $workout['intensity'];
        $kcal = $workout['kcal'];
        $exercisesJson = $workout['exercises'];
    }

    // ==========================================
    // CREATE: Add a custom workout
    // ==========================================

    if ($method === 'POST') {

        $stmt = $conn->prepare(
            'INSERT INTO custom_workouts
             (
                member_id,
                name,
                type,
                duration,
                intensity,
                kcal,
                exercises
             )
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

        $stmt->execute();

        $workoutId = (int) $stmt->insert_id;

        $stmt->close();

        respond(201, [
            'success' => true,
            'message' => 'Custom workout saved successfully.',
            'workout' => findWorkout(
                $conn,
                $workoutId,
                $memberId
            )
        ]);
    }

    // Validate workout ID for UPDATE and DELETE.
    $workoutId = filter_var(
        $_GET['id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$workoutId || $workoutId < 1) {
        respond(400, [
            'success' => false,
            'message' => 'Invalid workout ID.'
        ]);
    }

    // Verify that the workout belongs to the member.
    $existingWorkout = findWorkout(
        $conn,
        $workoutId,
        $memberId
    );

    if (!$existingWorkout) {
        respond(404, [
            'success' => false,
            'message' => 'Workout not found.'
        ]);
    }

    // ==========================================
    // UPDATE: Edit an existing custom workout
    // ==========================================

    if ($method === 'PUT') {

        $stmt = $conn->prepare(
            'UPDATE custom_workouts
             SET name = ?,
                 type = ?,
                 duration = ?,
                 intensity = ?,
                 kcal = ?,
                 exercises = ?,
                 updated_at = CURRENT_TIMESTAMP
             WHERE custom_workout_id = ?
             AND member_id = ?'
        );

        $stmt->bind_param(
            'ssisisii',
            $name,
            $type,
            $duration,
            $intensity,
            $kcal,
            $exercisesJson,
            $workoutId,
            $memberId
        );

        $stmt->execute();
        $stmt->close();

        respond(200, [
            'success' => true,
            'message' => 'Custom workout updated successfully.',
            'workout' => findWorkout(
                $conn,
                $workoutId,
                $memberId
            )
        ]);
    }

    // ==========================================
    // DELETE: Remove a custom workout
    // ==========================================

    if ($method === 'DELETE') {

        $stmt = $conn->prepare(
            'DELETE FROM custom_workouts
             WHERE custom_workout_id = ?
             AND member_id = ?'
        );

        $stmt->bind_param(
            'ii',
            $workoutId,
            $memberId
        );

        $stmt->execute();

        $deleted = $stmt->affected_rows;

        $stmt->close();

        if ($deleted === 0) {
            respond(404, [
                'success' => false,
                'message' => 'Workout not found.'
            ]);
        }

        respond(200, [
            'success' => true,
            'message' => 'Custom workout deleted successfully.'
        ]);
    }

} catch (Throwable $error) {

    error_log(
        'Custom workouts error: ' . $error->getMessage()
    );

    respond(500, [
        'success' => false,
        'message' => 'Unable to process the custom workout request.'
    ]);
}