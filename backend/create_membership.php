
<?php
header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/db.php";

function respond($status, $data) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    respond(405, [
        "success" => false,
        "message" => "Only POST requests are allowed."
    ]);
}

$input = json_decode(file_get_contents("php://input"), true);

if (!is_array($input)) {
    respond(400, [
        "success" => false,
        "message" => "Invalid form data."
    ]);
}

// Retrieve registration fields.
$fullName = trim($input["full_name"] ?? "");
$address = trim($input["address"] ?? "");
$contactNo = trim($input["contact_no"] ?? "");
$emergencyContact = trim($input["emergency_contact_no"] ?? "");
$membershipType = trim($input["membership_type"] ?? "");
$startingDate = $input["starting_date"] ?? "";
$offlineId = trim($input["offline_id"] ?? "");

// Retrieve password fields.
$password = $input["password"] ?? "";
$confirmPassword = $input["confirm_password"] ?? "";

$allowedPlans = [
    "Promo" => 1,
    "Regular" => 1,
    "Premium" => 1
];

// Validate required membership fields.
if (
    $fullName === "" ||
    $address === "" ||
    $contactNo === "" ||
    $emergencyContact === "" ||
    !isset($allowedPlans[$membershipType])
) {
    respond(422, [
        "success" => false,
        "message" => "Please complete all fields and select a valid plan."
    ]);
}

// Validate password data types.
if (
    !is_string($password) ||
    !is_string($confirmPassword)
) {
    respond(422, [
        "success" => false,
        "message" => "Invalid password format."
    ]);
}

// Validate password length.
if (strlen($password) < 8 || strlen($password) > 72) {
    respond(422, [
        "success" => false,
        "message" => "Password must be between 8 and 72 characters."
    ]);
}

// Validate password confirmation.
if ($password !== $confirmPassword) {
    respond(422, [
        "success" => false,
        "message" => "Passwords do not match."
    ]);
}

// Validate field lengths.
if (
    strlen($fullName) > 150 ||
    strlen($address) > 255 ||
    strlen($contactNo) > 20 ||
    strlen($emergencyContact) > 20
) {
    respond(422, [
        "success" => false,
        "message" => "One or more fields exceed the allowed length."
    ]);
}

// Validate contact numbers.
$phonePattern = '/^[0-9+() -]{7,20}$/';

if (
    !preg_match($phonePattern, $contactNo) ||
    !preg_match($phonePattern, $emergencyContact)
) {
    respond(422, [
        "success" => false,
        "message" => "Please enter valid contact numbers."
    ]);
}

// Validate the starting date.
$date = DateTimeImmutable::createFromFormat("!Y-m-d", $startingDate);
$dateErrors = DateTimeImmutable::getLastErrors();

if (
    !$date ||
    ($dateErrors !== false &&
        ($dateErrors["warning_count"] > 0 ||
         $dateErrors["error_count"] > 0)) ||
    $date->format("Y-m-d") !== $startingDate
) {
    respond(422, [
        "success" => false,
        "message" => "Please enter a valid starting date."
    ]);
}

if ($date < new DateTimeImmutable("today")) {
    respond(422, [
        "success" => false,
        "message" => "The starting date cannot be in the past."
    ]);
}

// All UI plans use the Monthly membership type (30 days).
$expirationDate = $date
    ->modify("+30 days")
    ->format("Y-m-d");

$membershipTypeId = $allowedPlans[$membershipType];

// Generate a secure password hash.
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

if ($passwordHash === false) {
    respond(500, [
        "success" => false,
        "message" => "Could not securely process the password."
    ]);
}

// Validate the optional idempotency key.
if ($offlineId !== "") {
    if (
        strlen($offlineId) > 100 ||
        !preg_match('/^[a-zA-Z0-9_-]+$/', $offlineId)
    ) {
        respond(422, [
            "success" => false,
            "message" => "Invalid offline registration ID."
        ]);
    }
}

try {
    // Check whether this offline registration was already processed.
    if ($offlineId !== "") {
        $check = $conn->prepare(
            "SELECT member_id, qr_token
             FROM members
             WHERE offline_id = ?
             LIMIT 1"
        );

        $check->bind_param("s", $offlineId);
        $check->execute();

        $existing = $check->get_result()->fetch_assoc();
        $check->close();

        if ($existing) {
            $qrToken = $existing["qr_token"];

            // Repair a missing QR token if necessary.
            if (empty($qrToken)) {
                $qrToken = bin2hex(random_bytes(32));

                $update = $conn->prepare(
                    "UPDATE members
                     SET qr_token = ?
                     WHERE member_id = ?"
                );

                $update->bind_param(
                    "si",
                    $qrToken,
                    $existing["member_id"]
                );

                $update->execute();
                $update->close();
            }

            respond(200, [
                "success" => true,
                "message" => "Membership was already registered.",
                "member_id" => (int) $existing["member_id"],
                "qr_token" => $qrToken,
                "duplicate" => true
            ]);
        }
    }

    // Generate a unique QR token.
    $qrToken = bin2hex(random_bytes(32));

    // Insert the new member and password hash.
    $sql = "INSERT INTO members
        (name, address, contact_no, emergency_contact_no,
         membership_type_id, starting_date, expiration_date,
         offline_id, qr_token, password_hash)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);

    $stmt->bind_param(
        "ssssisssss",
        $fullName,
        $address,
        $contactNo,
        $emergencyContact,
        $membershipTypeId,
        $startingDate,
        $expirationDate,
        $offlineId,
        $qrToken,
        $passwordHash
    );

    $stmt->execute();

    $memberId = $conn->insert_id;

    $stmt->close();

    respond(201, [
        "success" => true,
        "message" => "Membership registered successfully.",
        "member_id" => $memberId,
        "qr_token" => $qrToken,
        "duplicate" => false
    ]);

} catch (mysqli_sql_exception $e) {

    // Handle duplicate offline registrations caused by concurrent retries.
    if ($offlineId !== "" && (int) $e->getCode() === 1062) {
        try {
            $check = $conn->prepare(
                "SELECT member_id, qr_token
                 FROM members
                 WHERE offline_id = ?
                 LIMIT 1"
            );

            $check->bind_param("s", $offlineId);
            $check->execute();

            $existing = $check->get_result()->fetch_assoc();
            $check->close();

            if ($existing) {
                $qrToken = $existing["qr_token"];

                // Repair a missing QR token if necessary.
                if (empty($qrToken)) {
                    $qrToken = bin2hex(random_bytes(32));

                    $update = $conn->prepare(
                        "UPDATE members
                         SET qr_token = ?
                         WHERE member_id = ?"
                    );

                    $update->bind_param(
                        "si",
                        $qrToken,
                        $existing["member_id"]
                    );

                    $update->execute();
                    $update->close();
                }

                respond(200, [
                    "success" => true,
                    "message" => "Membership was already registered.",
                    "member_id" => (int) $existing["member_id"],
                    "qr_token" => $qrToken,
                    "duplicate" => true
                ]);
            }

        } catch (Throwable $lookupError) {
            error_log(
                "Offline membership duplicate lookup error: " .
                $lookupError->getMessage()
            );
        }
    }

    error_log(
        "Membership registration error: " . $e->getMessage()
    );

    respond(500, [
        "success" => false,
        "message" => "Unable to save membership. Please try again."
    ]);

} catch (Throwable $e) {

    error_log(
        "Membership registration error: " . $e->getMessage()
    );

    respond(500, [
        "success" => false,
        "message" => "Unable to save membership. Please try again."
    ]);
}
