<?php
require __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";

ensureSessionStarted();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../login.php");
    exit;
}

$email = strtolower(trim((string) ($_POST["email"] ?? "")));
$otp = trim((string) ($_POST["otp"] ?? ""));

if ($email === "" || $otp === "") {
    appdb_close($conn);
    header("Location: ../login.php?status=empty");
    exit;
}

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !str_ends_with($email, "@iskolarngbayan.pup.edu.ph")
) {
    appdb_close($conn);
    header("Location: ../login.php?status=email");
    exit;
}

$otpStmt = appdb_prepare(
    $conn,
    "SELECT otp_id, otp_hash, attempts
     FROM auth_otps
     WHERE email = ? AND purpose = 'login' AND expires_at > NOW()
     ORDER BY otp_id DESC
     LIMIT 1"
);
if (!$otpStmt) {
    appdb_close($conn);
    header("Location: ../login.php?status=failed");
    exit;
}

appdb_stmt_bind_param($otpStmt, "s", $email);
appdb_stmt_execute($otpStmt);

$otpId = 0;
$otpHash = "";
$attempts = 0;
appdb_stmt_bind_result($otpStmt, $otpId, $otpHash, $attempts);

if (!appdb_stmt_fetch($otpStmt)) {
    appdb_stmt_close($otpStmt);
    appdb_close($conn);
    header("Location: ../login.php?status=otp_expired");
    exit;
}
appdb_stmt_close($otpStmt);

if ((int) $attempts >= 5) {
    appdb_close($conn);
    header("Location: ../login.php?status=otp_attempts");
    exit;
}

if (!password_verify($otp, $otpHash)) {
    $attemptStmt = appdb_prepare(
        $conn,
        "UPDATE auth_otps SET attempts = attempts + 1 WHERE otp_id = ?"
    );
    if ($attemptStmt) {
        appdb_stmt_bind_param($attemptStmt, "i", $otpId);
        appdb_stmt_execute($attemptStmt);
        appdb_stmt_close($attemptStmt);
    }
    appdb_close($conn);
    header("Location: ../login.php?status=otp_invalid");
    exit;
}

$userStmt = appdb_prepare(
    $conn,
    "SELECT user_id, full_name, username, is_suspended
     FROM users
     WHERE email = ?
     LIMIT 1"
);
if (!$userStmt) {
    appdb_close($conn);
    header("Location: ../login.php?status=failed");
    exit;
}

appdb_stmt_bind_param($userStmt, "s", $email);
appdb_stmt_execute($userStmt);

$userId = 0;
$fullName = "";
$dbUsername = "";
$isSuspended = false;
appdb_stmt_bind_result($userStmt, $userId, $fullName, $dbUsername, $isSuspended);

if (!appdb_stmt_fetch($userStmt)) {
    appdb_stmt_close($userStmt);
    appdb_close($conn);
    header("Location: ../login.php?status=invalid");
    exit;
}
appdb_stmt_close($userStmt);

if ($isSuspended === true || $isSuspended === 1 || $isSuspended === "1" || $isSuspended === "t" || $isSuspended === "true") {
    appdb_close($conn);
    header("Location: ../login.php?status=suspended");
    exit;
}

$cleanupStmt = appdb_prepare($conn, "DELETE FROM auth_otps WHERE email = ? AND purpose = 'login'");
if ($cleanupStmt) {
    appdb_stmt_bind_param($cleanupStmt, "s", $email);
    appdb_stmt_execute($cleanupStmt);
    appdb_stmt_close($cleanupStmt);
}

$rememberMe = ($_POST["remember_me"] ?? "") === "1";
if ($rememberMe) {
    if (!issueRememberedLogin($conn, (int) $userId)) {
        appdb_close($conn);
        header("Location: ../login.php?status=remember_failed");
        exit;
    }
} elseif (isset($_COOKIE["pupmarket_remember"]) && !forgetRememberedLogin($conn)) {
    appdb_close($conn);
    header("Location: ../login.php?status=remember_failed");
    exit;
}

session_regenerate_id(true);

$_SESSION["user_id"] = (int) $userId;
$_SESSION["full_name"] = (string) $fullName;
$_SESSION["username"] = (string) $dbUsername;
$_SESSION["login_success"] = true;

appdb_close($conn);
header("Location: ../index.php");
exit;
