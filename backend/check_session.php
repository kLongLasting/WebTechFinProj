<?php
declare(strict_types=1);

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, no-cache, must-revalidate");

require_once __DIR__ . "/session.php";
start_secure_session();

$loggedIn = !empty($_SESSION["logged_in"])
    && !empty($_SESSION["member_id"]);

// Return login status for visitors who are not logged in.
if (!$loggedIn) {
    echo json_encode([
        "success" => true,
        "logged_in" => false,
        "member_name" => null,
        "profile_picture" => null
    ]);
    exit;
}

require_once __DIR__ . "/db.php";

try {
    $memberId = (int) $_SESSION["member_id"];

    // Retrieve the latest member information from the database.
    $stmt = $conn->prepare(
        "SELECT name, profile_picture
         FROM members
         WHERE member_id = ?
         LIMIT 1"
    );

    $stmt->bind_param("i", $memberId);
    $stmt->execute();

    $member = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    // Check whether the member account still exists.
    if (!$member) {
        $_SESSION = [];
        session_destroy();

        echo json_encode([
            "success" => true,
            "logged_in" => false,
            "member_name" => null,
            "profile_picture" => null
        ]);
        exit;
    }

    // Synchronize the session with the database.
    $_SESSION["member_name"] = $member["name"];
    $_SESSION["profile_picture"] = $member["profile_picture"];

    echo json_encode([
        "success" => true,
        "logged_in" => true,
        "member_name" => $member["name"],
        "profile_picture" => $member["profile_picture"]
    ]);

} catch (Throwable $e) {
    error_log("Session check error: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "logged_in" => false,
        "message" => "Unable to retrieve member information."
    ]);
}