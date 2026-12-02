<?php
session_start();

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function parseDateTimeValue($value): ?string
{
    if (!is_string($value) || trim($value) === '') {
        return null;
    }

    try {
        // Accept ISO 8601 timestamps from JavaScript, including UTC Z.
        $date = new DateTimeImmutable($value);
        $date = $date->setTimezone(new DateTimeZone('Asia/Manila'));

        return $date->format('Y-m-d H:i:s');
    } catch (Throwable $error) {
        return null;
    }
}

function validClientSessionId($value): bool
{
    return is_string($value) &&
        preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $value
        ) === 1;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, [
        'success' => false,
        'message' => 'Only POST requests are allowed.'
    ]);
}

// Identify the member using the authenticated login session.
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
        'message' => 'Please log in before recording workouts.'
    ]);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    respond(400, [
        'success' => false,
        'message' => 'Invalid JSON request.'
    ]);
}

$action = $input['action'] ?? '';

/*
 * ACTION: start
 * Preserved for compatibility with older clients.
 */
if ($action === 'start') {
    $workoutName = trim((string)($input['workout_name'] ?? ''));

    if ($workoutName === '' || mb_strlen($workoutName) > 100) {
        respond(400, [
            'success' => false,
            'message' => 'A workout name of at most 100 characters is required.'
        ]);
    }

    $clientSessionId = $input['client_session_id'] ?? null;

    if (
        $clientSessionId !== null &&
        !validClientSessionId($clientSessionId)
    ) {
        respond(400, [
            'success' => false,
            'message' => 'Invalid client session ID.'
        ]);
    }

    if ($clientSessionId !== null) {
        $stmt = $conn->prepare(
            'INSERT INTO workout_sessions
                (member_id, workout_name, client_session_id)
             VALUES (?, ?, ?)'
        );

        $stmt->bind_param(
            'iss',
            $memberId,
            $workoutName,
            $clientSessionId
        );
    } else {
        $stmt = $conn->prepare(
            'INSERT INTO workout_sessions
                (member_id, workout_name)
             VALUES (?, ?)'
        );

        $stmt->bind_param('is', $memberId, $workoutName);
    }

    if (!$stmt->execute()) {
        $stmt->close();

        respond(500, [
            'success' => false,
            'message' => 'Could not start workout.'
        ]);
    }

    $sessionId = $conn->insert_id;
    $stmt->close();

    respond(201, [
        'success' => true,
        'message' => 'Workout session started.',
        'session_id' => $sessionId,
        'member_id' => $memberId,
        'workout_name' => $workoutName
    ]);
}

/*
 * ACTION: finish
 * Preserved for clients that start a session on the server.
 */
if ($action === 'finish') {
    $sessionId = filter_var(
        $input['session_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $durationSeconds = filter_var(
        $input['duration_seconds'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (
        !$sessionId ||
        $sessionId < 1 ||
        $durationSeconds === false ||
        $durationSeconds < 0
    ) {
        respond(400, [
            'success' => false,
            'message' => 'Invalid session ID or duration.'
        ]);
    }

    $stmt = $conn->prepare(
        "UPDATE workout_sessions
         SET finished_at = NOW(),
             duration_seconds = ?,
             status = 'completed'
         WHERE session_id = ?
           AND member_id = ?
           AND status = 'in_progress'"
    );

    $stmt->bind_param(
        'iii',
        $durationSeconds,
        $sessionId,
        $memberId
    );

    if (!$stmt->execute()) {
        $stmt->close();

        respond(500, [
            'success' => false,
            'message' => 'Could not finish workout.'
        ]);
    }

    $updated = $stmt->affected_rows;
    $stmt->close();

    if ($updated !== 1) {
        respond(409, [
            'success' => false,
            'message' => 'Session not found, already finished, or not yours.'
        ]);
    }

    respond(200, [
        'success' => true,
        'message' => 'Workout completed.',
        'session_id' => $sessionId,
        'member_id' => $memberId,
        'duration_seconds' => $durationSeconds
    ]);
}

/*
 * ACTION: sync_completed
 * Uploads a completed workout saved offline.
 *
 * The client session ID provides idempotency. Ownership always comes
 * from the authenticated PHP session, never from the request body.
 */
if ($action === 'sync_completed') {
    $clientSessionId = $input['client_session_id'] ?? null;
    $expectedMemberId = filter_var(
        $input['expected_member_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $workoutName = trim((string)($input['workout_name'] ?? ''));

    $durationSeconds = filter_var(
        $input['duration_seconds'] ?? null,
        FILTER_VALIDATE_INT
    );

    $startedAt = parseDateTimeValue($input['started_at'] ?? null);
    $finishedAt = parseDateTimeValue($input['finished_at'] ?? null);

    if (!validClientSessionId($clientSessionId)) {
        respond(400, [
            'success' => false,
            'message' => 'Invalid client session ID.'
        ]);
    }

    if (
        $expectedMemberId === false ||
        $expectedMemberId === null ||
        $expectedMemberId < 1
    ) {
        respond(400, [
            'success' => false,
            'message' => 'The expected member ID is missing or invalid.'
        ]);
    }

    // A stale local member association must never sync into another account.
    if ((int)$expectedMemberId !== (int)$memberId) {
        respond(409, [
            'success' => false,
            'message' => 'The signed-in member does not match this workout. The workout remains on this device.'
        ]);
    }

    if ($workoutName === '' || mb_strlen($workoutName) > 100) {
        respond(400, [
            'success' => false,
            'message' => 'Invalid workout name.'
        ]);
    }

    if (
        $durationSeconds === false ||
        $durationSeconds < 60 ||
        $durationSeconds > 86400
    ) {
        respond(400, [
            'success' => false,
            'message' => 'Workout duration must be between 60 seconds and 24 hours.'
        ]);
    }

    if (!$startedAt || !$finishedAt) {
        respond(400, [
            'success' => false,
            'message' => 'Valid workout start and finish timestamps are required.'
        ]);
    }

    $startTimestamp = strtotime($startedAt);
    $finishTimestamp = strtotime($finishedAt);

    if (
        $startTimestamp === false ||
        $finishTimestamp === false ||
        $finishTimestamp < $startTimestamp
    ) {
        respond(400, [
            'success' => false,
            'message' => 'The workout timestamps are invalid.'
        ]);
    }

    // Look up this client's workout for the authenticated member.
    $stmt = $conn->prepare(
        'SELECT session_id, workout_name, status
         FROM workout_sessions
         WHERE member_id = ?
           AND client_session_id = ?
         LIMIT 1'
    );

    $stmt->bind_param('is', $memberId, $clientSessionId);

    if (!$stmt->execute()) {
        $stmt->close();

        respond(500, [
            'success' => false,
            'message' => 'Could not check existing workout.'
        ]);
    }

    $stmt->bind_result(
        $existingSessionId,
        $existingWorkoutName,
        $existingStatus
    );

    $exists = $stmt->fetch();
    $stmt->close();

    if ($exists) {
        $existingSessionId = (int)$existingSessionId;

        if ($existingStatus === 'completed') {
            // Retrying an already completed upload must not duplicate it.
            respond(200, [
                'success' => true,
                'message' => 'Workout was already synced.',
                'session_id' => $existingSessionId,
                'member_id' => $memberId,
                'already_synced' => true
            ]);
        }

        // Complete a matching in-progress session, if one exists.
        $stmt = $conn->prepare(
            "UPDATE workout_sessions
             SET workout_name = ?,
                 started_at = ?,
                 finished_at = ?,
                 duration_seconds = ?,
                 status = 'completed'
             WHERE session_id = ?
               AND member_id = ?
               AND client_session_id = ?
               AND status = 'in_progress'"
        );

        $stmt->bind_param(
            'sssiiis',
            $workoutName,
            $startedAt,
            $finishedAt,
            $durationSeconds,
            $existingSessionId,
            $memberId,
            $clientSessionId
        );

        if (!$stmt->execute()) {
            $stmt->close();

            respond(500, [
                'success' => false,
                'message' => 'Could not complete existing workout.'
            ]);
        }

        $updated = $stmt->affected_rows;
        $stmt->close();

        if ($updated === 1) {
            respond(200, [
                'success' => true,
                'message' => 'Workout synced.',
                'session_id' => $existingSessionId,
                'member_id' => $memberId,
                'already_synced' => false
            ]);
        }

        // Another request may have completed it at the same time.
        $stmt = $conn->prepare(
            'SELECT session_id, status
             FROM workout_sessions
             WHERE member_id = ?
               AND client_session_id = ?
             LIMIT 1'
        );

        $stmt->bind_param('is', $memberId, $clientSessionId);
        $stmt->execute();
        $stmt->bind_result($checkSessionId, $checkStatus);
        $found = $stmt->fetch();
        $stmt->close();

        if ($found && $checkStatus === 'completed') {
            respond(200, [
                'success' => true,
                'message' => 'Workout was already synced.',
                'session_id' => (int)$checkSessionId,
                'member_id' => $memberId,
                'already_synced' => true
            ]);
        }

        respond(409, [
            'success' => false,
            'message' => 'The existing workout could not be completed.'
        ]);
    }

    // No server record exists, so insert the completed offline workout.
    $stmt = $conn->prepare(
        "INSERT INTO workout_sessions
            (
                member_id,
                workout_name,
                client_session_id,
                started_at,
                finished_at,
                duration_seconds,
                status
            )
         VALUES (?, ?, ?, ?, ?, ?, 'completed')"
    );

    $stmt->bind_param(
        'issssi',
        $memberId,
        $workoutName,
        $clientSessionId,
        $startedAt,
        $finishedAt,
        $durationSeconds
    );

    if (!$stmt->execute()) {
        $errorNumber = $stmt->errno;
        $stmt->close();

        // A concurrent retry may have inserted the same ID.
        if ($errorNumber === 1062) {
            $stmt = $conn->prepare(
                'SELECT session_id, status
                 FROM workout_sessions
                 WHERE member_id = ?
                   AND client_session_id = ?
                 LIMIT 1'
            );

            $stmt->bind_param('is', $memberId, $clientSessionId);
            $stmt->execute();
            $stmt->bind_result($checkSessionId, $checkStatus);
            $found = $stmt->fetch();
            $stmt->close();

            if ($found && $checkStatus === 'completed') {
                respond(200, [
                    'success' => true,
                    'message' => 'Workout was already synced.',
                    'session_id' => (int)$checkSessionId,
                    'member_id' => $memberId,
                    'already_synced' => true
                ]);
            }
        }

        respond(500, [
            'success' => false,
            'message' => 'Could not save completed workout.'
        ]);
    }

    $sessionId = $conn->insert_id;
    $stmt->close();

    respond(201, [
        'success' => true,
        'message' => 'Offline workout synced.',
        'session_id' => $sessionId,
        'member_id' => $memberId,
        'already_synced' => false
    ]);
}

respond(400, [
    'success' => false,
    'message' => 'Unknown workout action.'
]);
