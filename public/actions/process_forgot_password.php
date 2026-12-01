<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";

ensureSessionStarted();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../forgot_password.php");
    exit;
}

$email = strtolower(trim($_POST["email"] ?? ""));
$otp = trim($_POST["otp"] ?? "");
$newPassword = $_POST["new_password"] ?? "";
$confirmPassword = $_POST["confirm_password"] ?? "";

$_SESSION["reset_old_email"] = $email;

if ($email === "" || $otp === "" || $newPassword === "" || $confirmPassword === "") {
    header("Location: ../forgot_password.php?status=empty");
    exit;
}

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !str_ends_with($email, "@iskolarngbayan.pup.edu.ph")
) {
    header("Location: ../forgot_password.php?status=email");
    exit;
}

if (!preg_match("/^\d{6}$/", $otp)) {
    header("Location: ../forgot_password.php?status=otp_required");
    exit;
}

$passwordLength = preg_match_all("/./us", $newPassword);
if ($passwordLength === false || $passwordLength < 6) {
    header("Location: ../forgot_password.php?status=password");
    exit;
}

if ($newPassword !== $confirmPassword) {
    header("Location: ../forgot_password.php?status=match");
    exit;
}

$resetStmt = appdb_prepare(
    $conn,
    "SELECT otp_id, otp_hash, attempts
     FROM auth_otps
     WHERE email = ? AND purpose = 'password_reset' AND expires_at > NOW()
     ORDER BY otp_id DESC
     LIMIT 1"
);
if (!$resetStmt) {
    appdb_close($conn);
    header("Location: ../forgot_password.php?status=failed");
    exit;
}

appdb_stmt_bind_param($resetStmt, "s", $email);
appdb_stmt_execute($resetStmt);

$resetId = 0;
$otpHash = "";
$attempts = 0;
appdb_stmt_bind_result($resetStmt, $resetId, $otpHash, $attempts);

if (!appdb_stmt_fetch($resetStmt)) {
    appdb_stmt_close($resetStmt);
    appdb_close($conn);
    header("Location: ../forgot_password.php?status=otp_expired");
    exit;
}
appdb_stmt_close($resetStmt);

if ((int) $attempts >= 5) {
    appdb_close($conn);
    header("Location: ../forgot_password.php?status=otp_attempts");
    exit;
}

if (!password_verify($otp, $otpHash)) {
    $attemptStmt = appdb_prepare(
        $conn,
        "UPDATE auth_otps SET attempts = attempts + 1 WHERE otp_id = ?"
    );
    if ($attemptStmt) {
        appdb_stmt_bind_param($attemptStmt, "i", $resetId);
        appdb_stmt_execute($attemptStmt);
        appdb_stmt_close($attemptStmt);
    }
    appdb_close($conn);
    header("Location: ../forgot_password.php?status=otp_invalid");
    exit;
}

$newHash = password_hash($newPassword, PASSWORD_DEFAULT);
$updateStmt = appdb_prepare($conn, "UPDATE users SET password = ? WHERE email = ?");
if (!$updateStmt) {
    appdb_close($conn);
    header("Location: ../forgot_password.php?status=failed");
    exit;
}

appdb_stmt_bind_param($updateStmt, "ss", $newHash, $email);
if (appdb_stmt_execute($updateStmt)) {
    appdb_stmt_close($updateStmt);

    $cleanupStmt = appdb_prepare($conn, "DELETE FROM auth_otps WHERE email = ? AND purpose = 'password_reset'");
    if ($cleanupStmt) {
        appdb_stmt_bind_param($cleanupStmt, "s", $email);
        appdb_stmt_execute($cleanupStmt);
        appdb_stmt_close($cleanupStmt);
    }

    unset($_SESSION["reset_old_email"]);
    appdb_close($conn);
    header("Location: ../login.php?status=password_reset");
    exit;
}

appdb_stmt_close($updateStmt);
appdb_close($conn);
header("Location: ../forgot_password.php?status=failed");
exit;
?>
