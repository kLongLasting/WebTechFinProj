<?php
declare(strict_types=1);

header("Content-Type: application/json; charset=utf-8");
session_start();

function respond(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    respond(405, ["success" => false, "message" => "Only POST requests are allowed."]);
}
if (empty($_SESSION["logged_in"]) || empty($_SESSION["member_id"])) {
    respond(401, ["success" => false, "message" => "Please log in first."]);
}

$input = json_decode(file_get_contents("php://input"), true);
if (!is_array($input)) {
    respond(400, ["success" => false, "message" => "Invalid profile data."]);
}

$name = trim((string)($input["name"] ?? ""));
$address = trim((string)($input["address"] ?? ""));
$contact = trim((string)($input["contact_no"] ?? ""));
$emergency = trim((string)($input["emergency_contact_no"] ?? ""));

if ($name === "" || mb_strlen($name) > 100) {
    respond(422, ["success" => false, "message" => "Name is required and must be 100 characters or fewer."]);
}
if (mb_strlen($address) > 255 || mb_strlen($contact) > 30 || mb_strlen($emergency) > 30) {
    respond(422, ["success" => false, "message" => "One or more profile fields are too long."]);
}

require_once __DIR__ . "/db.php";

try {
    $memberId = (int) $_SESSION["member_id"];
    $stmt = $conn->prepare(
        "UPDATE members
         SET name = ?, address = ?, contact_no = ?, emergency_contact_no = ?
         WHERE member_id = ?"
    );
    $stmt->bind_param("ssssi", $name, $address, $contact, $emergency, $memberId);
    $stmt->execute();

    if ($stmt->affected_rows < 0) {
        $stmt->close();
        respond(500, ["success" => false, "message" => "Profile update failed."]);
    }
    $stmt->close();

    $_SESSION["member_name"] = $name;

    respond(200, [
        "success" => true,
        "message" => "Your profile was updated.",
        "member_name" => $name
    ]);
} catch (Throwable $e) {
    error_log("Update profile error: " . $e->getMessage());
    respond(500, ["success" => false, "message" => "Unable to update your profile."]);
}
