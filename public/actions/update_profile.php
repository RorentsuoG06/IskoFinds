<?php
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Services/StorageService.php";

requireAuth("../login.php");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../profile.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$fullName = trim($_POST["full_name"] ?? "");
$username = trim($_POST["username"] ?? "");
$course = trim($_POST["course"] ?? "");
$yearLevel = trim($_POST["year_level"] ?? "");
$contactInfo = trim($_POST["contact_info"] ?? "");
$bio = trim($_POST["bio"] ?? "");

if ($fullName === "" || $username === "") {
    header("Location: ../profile.php?status=empty");
    exit;
}

if (!preg_match("/^[A-Za-z0-9_]{3,30}$/", $username)) {
    header("Location: ../profile.php?status=username_invalid");
    exit;
}

/* Check username uniqueness excluding the current user. */
$checkStmt = appdb_prepare(
    $conn,
    "SELECT user_id FROM users WHERE username = ? AND user_id != ? LIMIT 1"
);
if (!$checkStmt) {
    appdb_close($conn);
    header("Location: ../profile.php?status=failed");
    exit;
}

appdb_stmt_bind_param($checkStmt, "si", $username, $userId);
appdb_stmt_execute($checkStmt);
appdb_stmt_store_result($checkStmt);

if (appdb_stmt_num_rows($checkStmt) > 0) {
    appdb_stmt_close($checkStmt);
    appdb_close($conn);
    header("Location: ../profile.php?status=username_taken");
    exit;
}
appdb_stmt_close($checkStmt);

/* Fetch current avatar_path in case we replace it. */
$currentAvatar = null;
$avatarStmt = appdb_prepare($conn, "SELECT avatar_path FROM users WHERE user_id = ? LIMIT 1");
if ($avatarStmt) {
    appdb_stmt_bind_param($avatarStmt, "i", $userId);
    appdb_stmt_execute($avatarStmt);
    appdb_stmt_bind_result($avatarStmt, $currentAvatar);
    appdb_stmt_fetch($avatarStmt);
    appdb_stmt_close($avatarStmt);
}

$newAvatarPath = $currentAvatar;

if (isset($_FILES["avatar"]) && $_FILES["avatar"]["error"] !== UPLOAD_ERR_NO_FILE) {
    $file = $_FILES["avatar"];
    if ($file["error"] !== UPLOAD_ERR_OK || $file["size"] > 2 * 1024 * 1024) {
        appdb_close($conn);
        header("Location: ../profile.php?status=avatar_invalid");
        exit;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file["tmp_name"]);
    $allowedTypes = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp"
    ];

    if (!isset($allowedTypes[$mimeType])) {
        appdb_close($conn);
        header("Location: ../profile.php?status=avatar_invalid");
        exit;
    }

    $saved = storageUploadImage(
        $file["tmp_name"],
        $mimeType,
        $allowedTypes[$mimeType],
        "avatars",
        "avatar_" . $userId . "_" . bin2hex(random_bytes(8)),
        400
    );

    if ($saved === null) {
        appdb_close($conn);
        header("Location: ../profile.php?status=failed");
        exit;
    }

    $newAvatarPath = $saved["url"];

    if (!empty($currentAvatar)) {
        storageDeleteImage((string) $currentAvatar);
    }
}

$courseParam = $course !== "" ? mb_substr($course, 0, 150) : null;
$yearLevelParam = $yearLevel !== "" ? mb_substr($yearLevel, 0, 30) : null;
$contactInfoParam = $contactInfo !== "" ? mb_substr($contactInfo, 0, 100) : null;
$bioParam = $bio !== "" ? mb_substr($bio, 0, 255) : null;

$updateStmt = appdb_prepare(
    $conn,
    "UPDATE users
     SET full_name = ?, username = ?, course = ?, year_level = ?, contact_info = ?, bio = ?, avatar_path = ?
     WHERE user_id = ?"
);

if (!$updateStmt) {
    appdb_close($conn);
    header("Location: ../profile.php?status=failed");
    exit;
}

appdb_stmt_bind_param(
    $updateStmt,
    "sssssssi",
    $fullName,
    $username,
    $courseParam,
    $yearLevelParam,
    $contactInfoParam,
    $bioParam,
    $newAvatarPath,
    $userId
);

if (appdb_stmt_execute($updateStmt)) {
    $_SESSION["full_name"] = $fullName;
    $_SESSION["username"] = $username;
    appdb_stmt_close($updateStmt);
    appdb_close($conn);
    header("Location: ../profile.php?status=profile_updated");
    exit;
}

appdb_stmt_close($updateStmt);
appdb_close($conn);
header("Location: ../profile.php?status=failed");
exit;
?>
