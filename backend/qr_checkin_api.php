<?php
session_start();

require_once "db.php";

header("Content-Type: application/json; charset=UTF-8");

date_default_timezone_set("Asia/Manila");

function respond($status, $data) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function setCheckedInMember($memberId) {
    session_regenerate_id(true);
    $_SESSION["checked_in_member_id"] = (int) $memberId;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    respond(405, [
        "success" => false,
        "message" => "Use POST to check in."
    ]);
}

$input = json_decode(file_get_contents("php://input"), true);

if (!is_array($input)) {
    respond(400, [
        "success" => false,
        "message" => "Invalid JSON request."
    ]);
}

$token = trim($input["qr_token"] ?? "");
$requestId = $input["request_id"] ?? null;
$interactiveCheckin = ($input["interactive_checkin"] ?? false) === true;

if (!preg_match('/^[a-fA-F0-9]{64}$/', $token)) {
    respond(400, [
        "success" => false,
        "message" => "Invalid QR code."
    ]);
}

if ($requestId !== null) {
    if (
        !is_string($requestId) ||
        !preg_match(
            '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/',
            $requestId
        )
    ) {
        respond(400, [
            "success" => false,
            "message" => "Invalid check-in request ID."
        ]);
    }
}

try {

    $stmt = $conn->prepare(
        "SELECT member_id, name, expiration_date
         FROM members
         WHERE qr_token = ?
         LIMIT 1"
    );

    if (!$stmt) {
        respond(500, [
            "success" => false,
            "message" => "Could not prepare the member lookup."
        ]);
    }

    $stmt->bind_param("s", $token);

    if (!$stmt->execute()) {
        $stmt->close();

        respond(500, [
            "success" => false,
            "message" => "Could not verify the QR code."
        ]);
    }

    $result = $stmt->get_result();
    $member = $result->fetch_assoc();
    $stmt->close();

    if (!$member) {
        respond(404, [
            "success" => false,
            "message" => "Member QR code not found."
        ]);
    }

    $memberId = (int) $member["member_id"];

    if ($requestId !== null) {
        $stmt = $conn->prepare(
            "SELECT checkin_id, member_id, checkin_date, time_in
             FROM check_ins
             WHERE offline_request_id = ?
             LIMIT 1"
        );

        if (!$stmt) {
            respond(500, [
                "success" => false,
                "message" => "Could not verify the check-in request."
            ]);
        }

        $stmt->bind_param("s", $requestId);

        if (!$stmt->execute()) {
            $stmt->close();

            respond(500, [
                "success" => false,
                "message" => "Could not verify the check-in request."
            ]);
        }

        $existingRequest = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($existingRequest) {
            if ((int) $existingRequest["member_id"] !== $memberId) {
                respond(409, [
                    "success" => false,
                    "message" => "This request ID belongs to another check-in."
                ]);
            }

            if ($interactiveCheckin) {
                setCheckedInMember($memberId);
            }

            respond(200, [
                "success" => true,
                "message" => "This check-in was already recorded.",
                "member_id" => $memberId,
                "member_name" => $member["name"],
                "checkin_id" => (int) $existingRequest["checkin_id"],
                "checkin_date" => $existingRequest["checkin_date"],
                "time_in" => $existingRequest["time_in"],
                "already_recorded" => true
            ]);
        }
    }

    $today = date("Y-m-d");
    $expirationDate = $member["expiration_date"];

    if (
        !empty($expirationDate) &&
        $expirationDate < $today
    ) {
        respond(403, [
            "success" => false,
            "message" => "Your membership has expired. Please renew it before checking in."
        ]);
    }

    $stmt = $conn->prepare(
        "SELECT checkin_id, checkin_date, time_in
         FROM check_ins
         WHERE member_id = ?
           AND checkin_date = ?
         LIMIT 1"
    );

    if (!$stmt) {
        respond(500, [
            "success" => false,
            "message" => "Could not check today's attendance."
        ]);
    }

    $stmt->bind_param("is", $memberId, $today);

    if (!$stmt->execute()) {
        $stmt->close();

        respond(500, [
            "success" => false,
            "message" => "Could not check today's attendance."
        ]);
    }

    $existingCheckin = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existingCheckin) {
        respond(409, [
            "success" => false,
            "message" => "You have already checked in today.",
            "member_id" => $memberId,
            "member_name" => $member["name"],
            "checkin_id" => (int) $existingCheckin["checkin_id"],
            "checkin_date" => $existingCheckin["checkin_date"],
            "time_in" => $existingCheckin["time_in"]
        ]);
    }

    $timeIn = date("H:i:s");

    if ($requestId !== null) {
        $stmt = $conn->prepare(
            "INSERT INTO check_ins
                (member_id, checkin_date, time_in, offline_request_id)
             VALUES (?, ?, ?, ?)"
        );

        if (!$stmt) {
            respond(500, [
                "success" => false,
                "message" => "Could not prepare the check-in."
            ]);
        }

        $stmt->bind_param(
            "isss",
            $memberId,
            $today,
            $timeIn,
            $requestId
        );
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO check_ins
                (member_id, checkin_date, time_in)
             VALUES (?, ?, ?)"
        );

        if (!$stmt) {
            respond(500, [
                "success" => false,
                "message" => "Could not prepare the check-in."
            ]);
        }

        $stmt->bind_param(
            "iss",
            $memberId,
            $today,
            $timeIn
        );
    }

    if (!$stmt->execute()) {
        $errorCode = $stmt->errno;
        $stmt->close();

        if ($requestId !== null && $errorCode === 1062) {
            $stmt = $conn->prepare(
                "SELECT checkin_id, member_id, checkin_date, time_in
                 FROM check_ins
                 WHERE offline_request_id = ?
                 LIMIT 1"
            );

            if ($stmt) {
                $stmt->bind_param("s", $requestId);

                if ($stmt->execute()) {
                    $racedRequest = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if ($racedRequest) {
                        if ((int) $racedRequest["member_id"] !== $memberId) {
                            respond(409, [
                                "success" => false,
                                "message" => "This request ID belongs to another check-in."
                            ]);
                        }

                        if ($interactiveCheckin) {
                            setCheckedInMember($memberId);
                        }

                        respond(200, [
                            "success" => true,
                            "message" => "This check-in was already recorded.",
                            "member_id" => $memberId,
                            "member_name" => $member["name"],
                            "checkin_id" => (int) $racedRequest["checkin_id"],
                            "checkin_date" => $racedRequest["checkin_date"],
                            "time_in" => $racedRequest["time_in"],
                            "already_recorded" => true
                        ]);
                    }
                } else {
                    $stmt->close();
                }
            }
        }

        respond(500, [
            "success" => false,
            "message" => "Could not save the check-in."
        ]);
    }

    $checkinId = (int) $stmt->insert_id;
    $stmt->close();

    if ($interactiveCheckin) {
        setCheckedInMember($memberId);
    }

    respond(201, [
        "success" => true,
        "message" => "Check-in recorded successfully.",
        "member_id" => $memberId,
        "member_name" => $member["name"],
        "checkin_id" => $checkinId,
        "checkin_date" => $today,
        "time_in" => $timeIn,
        "already_recorded" => false
    ]);

} catch (Throwable $e) {
    error_log("QR check-in API error: " . $e->getMessage());

    respond(500, [
        "success" => false,
        "message" => "An unexpected error occurred while checking in."
    ]);
}
?>
