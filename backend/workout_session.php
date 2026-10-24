<?php
session_start();

header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/db.php";

date_default_timezone_set("Asia/Manila");

function respond($status, $data) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    respond(405, [
        "success" => false,
        "message" => "Use POST for workout session actions."
    ]);
}

$memberId = filter_var(
    $_SESSION["checked_in_member_id"] ?? null,
    FILTER_VALIDATE_INT
);

if ($memberId === false || $memberId === null || $memberId <= 0) {
    respond(401, [
        "success" => false,
        "message" => "Please scan your member QR code before starting a workout."
    ]);
}

$input = json_decode(file_get_contents("php://input"), true);

if (!is_array($input)) {
    respond(400, [
        "success" => false,
        "message" => "Invalid JSON request."
    ]);
}

$action = $input["action"] ?? "";

if ($action === "start") {
    $workoutName = trim($input["workout_name"] ?? "");

    if ($workoutName === "") {
        respond(400, [
            "success" => false,
            "message" => "Workout name is required."
        ]);
    }

    if (mb_strlen($workoutName) > 100) {
        respond(400, [
            "success" => false,
            "message" => "Workout name must not exceed 100 characters."
        ]);
    }

    $stmt = $conn->prepare(
        "INSERT INTO workout_sessions (member_id, workout_name)
         VALUES (?, ?)"
    );

    if (!$stmt) {
        error_log("Workout session prepare failed: " . $conn->error);

        respond(500, [
            "success" => false,
            "message" => "Could not prepare the workout session."
        ]);
    }

    $stmt->bind_param("is", $memberId, $workoutName);

    if (!$stmt->execute()) {
        error_log("Workout session insert failed: " . $stmt->error);
        $stmt->close();

        respond(500, [
            "success" => false,
            "message" => "Could not start the workout session."
        ]);
    }

    $sessionId = (int) $stmt->insert_id;
    $stmt->close();

    respond(201, [
        "success" => true,
        "message" => "Workout started.",
        "session_id" => $sessionId,
        "member_id" => $memberId,
        "workout_name" => $workoutName
    ]);
}

if ($action === "finish") {
    $sessionId = filter_var(
        $input["session_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    $duration = filter_var(
        $input["duration_seconds"] ?? null,
        FILTER_VALIDATE_INT
    );

    if (
        $sessionId === false ||
        $sessionId === null ||
        $sessionId <= 0 ||
        $duration === false ||
        $duration === null ||
        $duration < 0
    ) {
        respond(400, [
            "success" => false,
            "message" => "A valid session ID and duration are required."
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

    if (!$stmt) {
        error_log("Workout session update prepare failed: " . $conn->error);

        respond(500, [
            "success" => false,
            "message" => "Could not prepare the session update."
        ]);
    }

    $stmt->bind_param("iii", $duration, $sessionId, $memberId);

    if (!$stmt->execute()) {
        error_log("Workout session update failed: " . $stmt->error);
        $stmt->close();

        respond(500, [
            "success" => false,
            "message" => "Could not finish the workout."
        ]);
    }

    $updated = $stmt->affected_rows;
    $stmt->close();

    if ($updated !== 1) {
        respond(409, [
            "success" => false,
            "message" => "Session not found, already finished, or not yours."
        ]);
    }

    respond(200, [
        "success" => true,
        "message" => "Workout completed and saved.",
        "session_id" => (int) $sessionId,
        "member_id" => $memberId,
        "duration_seconds" => (int) $duration
    ]);
}

respond(400, [
    "success" => false,
    "message" => "Unknown action. Use start or finish."
]);
?>
