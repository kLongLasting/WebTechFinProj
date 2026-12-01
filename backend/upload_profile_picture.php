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
if (!isset($_FILES["profile_picture"])) {
    respond(400, ["success" => false, "message" => "Choose an image to upload."]);
}

$file = $_FILES["profile_picture"];
if ($file["error"] !== UPLOAD_ERR_OK) {
    respond(400, ["success" => false, "message" => "The image upload failed."]);
}
if ($file["size"] <= 0 || $file["size"] > 2 * 1024 * 1024) {
    respond(413, ["success" => false, "message" => "Image must be 2 MB or smaller."]);
}

$tmpPath = $file["tmp_name"];
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($tmpPath);

$allowed = [
    "image/jpeg" => "jpg",
    "image/png" => "png",
    "image/webp" => "webp"
];

if (!isset($allowed[$mime]) || @getimagesize($tmpPath) === false) {
    respond(415, ["success" => false, "message" => "Only valid JPG, PNG, or WebP images are allowed."]);
}

require_once __DIR__ . "/db.php";

$memberId = (int) $_SESSION["member_id"];
$publicUploadDir = dirname(__DIR__) . "/public/uploads/profile";
$relativePath = "uploads/profile/" . bin2hex(random_bytes(16)) . "." . $allowed[$mime];
$destination = $publicUploadDir . "/" . basename($relativePath);

try {
    if (!is_dir($publicUploadDir) && !mkdir($publicUploadDir, 0755, true) && !is_dir($publicUploadDir)) {
        respond(500, ["success" => false, "message" => "Unable to prepare the upload directory."]);
    }

    $stmt = $conn->prepare("SELECT profile_picture FROM members WHERE member_id = ? LIMIT 1");
    $stmt->bind_param("i", $memberId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        respond(404, ["success" => false, "message" => "Member account not found."]);
    }

    if (!move_uploaded_file($tmpPath, $destination)) {
        respond(500, ["success" => false, "message" => "Unable to save the uploaded image."]);
    }

    $stmt = $conn->prepare("UPDATE members SET profile_picture = ? WHERE member_id = ?");
    $stmt->bind_param("si", $relativePath, $memberId);
    $stmt->execute();
    $stmt->close();

    // Remove the previous image only when it is inside this member-upload directory.
    $oldPath = (string)($row["profile_picture"] ?? "");
    if (str_starts_with($oldPath, "uploads/profile/")) {
        $oldFile = dirname(__DIR__) . "/public/" . $oldPath;
        $realUploadDir = realpath($publicUploadDir);
        $realOldFile = realpath($oldFile);
        if ($realUploadDir && $realOldFile && str_starts_with($realOldFile, $realUploadDir . DIRECTORY_SEPARATOR) && is_file($realOldFile)) {
            @unlink($realOldFile);
        }
    }

    $_SESSION["profile_picture"] = $relativePath;

    respond(200, [
        "success" => true,
        "message" => "Profile picture updated.",
        "profile_picture" => $relativePath
    ]);
} catch (Throwable $e) {
    if (is_file($destination)) {
        @unlink($destination);
    }
    error_log("Profile picture upload error: " . $e->getMessage());
    respond(500, ["success" => false, "message" => "Unable to update your profile picture."]);
}
