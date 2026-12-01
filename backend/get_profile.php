<?php
declare(strict_types=1);

header("Content-Type: application/json; charset=utf-8");
session_start();

function respond(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if (empty($_SESSION["logged_in"]) || empty($_SESSION["member_id"])) {
    respond(401, ["success" => false, "message" => "Please log in first."]);
}

require_once __DIR__ . "/db.php";

try {
    $memberId = (int) $_SESSION["member_id"];

    $stmt = $conn->prepare(
        "SELECT m.member_id, m.name, m.address, m.contact_no,
                m.emergency_contact_no, m.starting_date, m.expiration_date,
                m.profile_picture, mt.type_name
         FROM members m
         LEFT JOIN membership_types mt
           ON mt.membership_type_id = m.membership_type_id
         WHERE m.member_id = ?
         LIMIT 1"
    );
    $stmt->bind_param("i", $memberId);
    $stmt->execute();
    $profile = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$profile) {
        session_unset();
        session_destroy();
        respond(404, ["success" => false, "message" => "Member account not found."]);
    }

    respond(200, ["success" => true, "profile" => $profile]);
} catch (Throwable $e) {
    error_log("Get profile error: " . $e->getMessage());
    respond(500, ["success" => false, "message" => "Unable to load your profile."]);
}
