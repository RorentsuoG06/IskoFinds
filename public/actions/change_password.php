<?php
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../config/database.php";

requireAuth("../login.php");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../profile.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$currentPassword = $_POST["current_password"] ?? "";
$newPassword = $_POST["new_password"] ?? "";
$confirmPassword = $_POST["confirm_password"] ?? "";

if ($currentPassword === "" || $newPassword === "" || $confirmPassword === "") {
    header("Location: ../profile.php?status=pw_empty");
    exit;
}

$passwordLength = preg_match_all("/./us", $newPassword);
if ($passwordLength === false || $passwordLength < 6) {
    header("Location: ../profile.php?status=pw_length");
    exit;
}

if ($newPassword !== $confirmPassword) {
    header("Location: ../profile.php?status=pw_match");
    exit;
}

$stmt = appdb_prepare($conn, "SELECT password FROM users WHERE user_id = ? LIMIT 1");
if (!$stmt) {
    appdb_close($conn);
    header("Location: ../profile.php?status=failed");
    exit;
}

appdb_stmt_bind_param($stmt, "i", $userId);
appdb_stmt_execute($stmt);
$passwordHash = "";
appdb_stmt_bind_result($stmt, $passwordHash);

if (!appdb_stmt_fetch($stmt) || !password_verify($currentPassword, $passwordHash)) {
    appdb_stmt_close($stmt);
    appdb_close($conn);
    header("Location: ../profile.php?status=pw_current");
    exit;
}
appdb_stmt_close($stmt);

$newHash = password_hash($newPassword, PASSWORD_DEFAULT);
$updateStmt = appdb_prepare($conn, "UPDATE users SET password = ? WHERE user_id = ?");
if (!$updateStmt) {
    appdb_close($conn);
    header("Location: ../profile.php?status=failed");
    exit;
}

appdb_stmt_bind_param($updateStmt, "si", $newHash, $userId);
if (appdb_stmt_execute($updateStmt)) {
    appdb_stmt_close($updateStmt);
    appdb_close($conn);
    header("Location: ../profile.php?status=password_updated");
    exit;
}

appdb_stmt_close($updateStmt);
appdb_close($conn);
header("Location: ../profile.php?status=failed");
exit;
?>
