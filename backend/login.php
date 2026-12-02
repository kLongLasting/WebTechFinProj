<?php
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Only POST requests are allowed."
    ]);
    exit;
}

require_once __DIR__ . "/db.php";

function respond($status, $data) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Read JSON request.
$input = json_decode(file_get_contents("php://input"), true);

if (!is_array($input)) {
    respond(400, [
        "success" => false,
        "message" => "Invalid login request."
    ]);
}

// Retrieve login credentials.
$memberName = trim($input["member_name"] ?? "");
$password = $input["password"] ?? "";

if ($memberName === "" || !is_string($password) || $password === "") {
    respond(422, [
        "success" => false,
        "message" => "Please enter your member name and password."
    ]);
}

if (strlen($memberName) > 150 || strlen($password) > 72) {
    respond(422, [
        "success" => false,
        "message" => "Invalid member name or password."
    ]);
}

try {
    // Find accounts with the registered member name.
    $stmt = $conn->prepare(
        "SELECT member_id, name, password_hash
         FROM members
         WHERE name = ?"
    );

    $stmt->bind_param("s", $memberName);
    $stmt->execute();

    $result = $stmt->get_result();

    $matchedMember = null;
    $matchCount = 0;

    // Verify the password against matching accounts.
    while ($member = $result->fetch_assoc()) {
        if (
            !empty($member["password_hash"]) &&
            password_verify($password, $member["password_hash"])
        ) {
            $matchedMember = $member;
            $matchCount++;
        }
    }

    $stmt->close();

    if ($matchCount === 0) {
        respond(401, [
            "success" => false,
            "message" => "Invalid member name or password."
        ]);
    }

    // Avoid logging into the wrong account if duplicate
    // names also have the same password.
    if ($matchCount > 1) {
        respond(409, [
            "success" => false,
            "message" => "Multiple accounts match these credentials. Please contact the gym administrator."
        ]);
    }

    // Start a secure PHP session.
    session_set_cookie_params([
        "httponly" => true,
        "secure" => !empty($_SERVER["HTTPS"]) &&
                    $_SERVER["HTTPS"] !== "off",
        "samesite" => "Lax"
    ]);

    session_start();

    // Prevent session fixation.
    session_regenerate_id(true);

    // Store authenticated member information.
    $_SESSION["member_id"] = (int) $matchedMember["member_id"];
    $_SESSION["member_name"] = $matchedMember["name"];
    $_SESSION["logged_in"] = true;

    $isHttps = !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off";
    $cookieOptions = [
        "expires"  => 0,
        "path"     => "/",
        "secure"   => $isHttps,
        "httponly" => true,
        "samesite" => "Lax"
    ];

    if (($input["remember_me"] ?? false) === true) {
        $cookieOptions["expires"] = time() + (60 * 60 * 24 * 30); // 30 days
        // Use the name from the database, not the raw user input.
        setcookie("gymtrack_member_name", (string) $matchedMember["name"], $cookieOptions);
    } elseif (isset($_COOKIE["gymtrack_member_name"])) {
        // User unchecked the box: delete the old cookie.
        $cookieOptions["expires"] = time() - 3600;
        setcookie("gymtrack_member_name", "", $cookieOptions);
    }

    respond(200, [
        "success" => true,
        "message" => "Login successful.",
        "member_id" => (int) $matchedMember["member_id"],
        "member_name" => $matchedMember["name"]
    ]);

} catch (Throwable $e) {
    error_log("Member login error: " . $e->getMessage());

    respond(500, [
        "success" => false,
        "message" => "Unable to process login. Please try again."
    ]);
}
