<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Services/ResendService.php";

header("Content-Type: application/json; charset=UTF-8");

function jsonLoginOtpResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    jsonLoginOtpResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

$raw = file_get_contents("php://input");
$body = json_decode($raw ?: "", true);
$email = strtolower(trim((string) ($body["email"] ?? $_POST["email"] ?? "")));

if ($email === "") {
    jsonLoginOtpResponse(400, ["success" => false, "message" => "Please enter your PUP Webmail first."]);
}

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !str_ends_with($email, "@iskolarngbayan.pup.edu.ph")
) {
    jsonLoginOtpResponse(400, [
        "success" => false,
        "message" => "Use your valid @iskolarngbayan.pup.edu.ph PUP Webmail."
    ]);
}

$userStmt = appdb_prepare($conn, "SELECT user_id FROM users WHERE email = ? LIMIT 1");
if (!$userStmt) {
    appdb_close($conn);
    jsonLoginOtpResponse(500, ["success" => false, "message" => "Database error. Please try again."]);
}

appdb_stmt_bind_param($userStmt, "s", $email);
appdb_stmt_execute($userStmt);
appdb_stmt_store_result($userStmt);

if (appdb_stmt_num_rows($userStmt) === 0) {
    appdb_stmt_close($userStmt);
    appdb_close($conn);
    jsonLoginOtpResponse(404, [
        "success" => false,
        "message" => "No account is registered with that PUP Webmail. Please create an account first."
    ]);
}
appdb_stmt_close($userStmt);

/* Enforce a 60-second cooldown between sign-in code requests. */
$cooldownStmt = appdb_prepare(
    $conn,
    "SELECT created_at
     FROM auth_otps
     WHERE email = ? AND purpose = 'login'
     ORDER BY otp_id DESC
     LIMIT 1"
);
if ($cooldownStmt) {
    appdb_stmt_bind_param($cooldownStmt, "s", $email);
    appdb_stmt_execute($cooldownStmt);
    $createdAt = null;
    appdb_stmt_bind_result($cooldownStmt, $createdAt);
    if (appdb_stmt_fetch($cooldownStmt) && $createdAt !== null) {
        $elapsed = max(0, time() - (new DateTimeImmutable(
            (string) $createdAt,
            new DateTimeZone("UTC")
        ))->getTimestamp());
    } else {
        $elapsed = 60;
    }
    if ($elapsed < 60) {
        $retryAfter = 60 - $elapsed;
        appdb_stmt_close($cooldownStmt);
        appdb_close($conn);
        jsonLoginOtpResponse(429, [
            "success" => false,
            "message" => "Please wait {$retryAfter}s before requesting a new sign-in code.",
            "retry_after" => $retryAfter
        ]);
    }
    appdb_stmt_close($cooldownStmt);
}

$otp = str_pad((string) random_int(0, 999999), 6, "0", STR_PAD_LEFT);
$otpHash = password_hash($otp, PASSWORD_DEFAULT);
$expiresAt = gmdate("Y-m-d H:i:s", time() + 600);

$deleteStmt = appdb_prepare($conn, "DELETE FROM auth_otps WHERE email = ? AND purpose = 'login'");
if ($deleteStmt) {
    appdb_stmt_bind_param($deleteStmt, "s", $email);
    appdb_stmt_execute($deleteStmt);
    appdb_stmt_close($deleteStmt);
}

$insertStmt = appdb_prepare(
    $conn,
    "INSERT INTO auth_otps (email, purpose, otp_hash, expires_at)
     VALUES (?, 'login', ?, ?)"
);
if (!$insertStmt) {
    appdb_close($conn);
    jsonLoginOtpResponse(500, ["success" => false, "message" => "Failed to create sign-in code."]);
}

appdb_stmt_bind_param($insertStmt, "sss", $email, $otpHash, $expiresAt);
if (!appdb_stmt_execute($insertStmt)) {
    appdb_stmt_close($insertStmt);
    appdb_close($conn);
    jsonLoginOtpResponse(500, ["success" => false, "message" => "Failed to store sign-in code."]);
}
$insertedOtpId = appdb_insert_id($conn);
appdb_stmt_close($insertStmt);

$sendResult = sendOtpEmailWithResend($email, $otp, "login");
if (!$sendResult["success"]) {
    $cleanupStmt = appdb_prepare($conn, "DELETE FROM auth_otps WHERE otp_id = ?");
    if ($cleanupStmt) {
        appdb_stmt_bind_param($cleanupStmt, "i", $insertedOtpId);
        appdb_stmt_execute($cleanupStmt);
        appdb_stmt_close($cleanupStmt);
    }
    appdb_close($conn);
    jsonLoginOtpResponse(500, ["success" => false, "message" => $sendResult["error"]]);
}

appdb_close($conn);
jsonLoginOtpResponse(200, [
    "success" => true,
    "message" => "Sign-in code sent to your PUP Webmail. It expires in 10 minutes."
]);
