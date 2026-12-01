<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Services/ResendService.php";

header("Content-Type: application/json; charset=UTF-8");

function jsonResetResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    jsonResetResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

$rawBody = file_get_contents("php://input");
$jsonInput = json_decode($rawBody ?: "", true);
$email = is_array($jsonInput) && isset($jsonInput["email"])
    ? $jsonInput["email"]
    : ($_POST["email"] ?? "");

$email = strtolower(trim((string) $email));

if (
    $email === "" ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !str_ends_with($email, "@iskolarngbayan.pup.edu.ph")
) {
    jsonResetResponse(422, [
        "success" => false,
        "message" => "Please enter a valid @iskolarngbayan.pup.edu.ph email address."
    ]);
}

/* Verify the account exists before sending a reset code. */
$userStmt = appdb_prepare($conn, "SELECT user_id FROM users WHERE email = ? LIMIT 1");
if (!$userStmt) {
    appdb_close($conn);
    jsonResetResponse(500, ["success" => false, "message" => "Database error while checking account."]);
}

appdb_stmt_bind_param($userStmt, "s", $email);
appdb_stmt_execute($userStmt);
appdb_stmt_store_result($userStmt);

if (appdb_stmt_num_rows($userStmt) === 0) {
    appdb_stmt_close($userStmt);
    appdb_close($conn);
    jsonResetResponse(404, ["success" => false, "message" => "No account is registered with that PUP Webmail."]);
}
appdb_stmt_close($userStmt);

/* Enforce a 60-second cooldown between reset code requests. */
$cooldownStmt = appdb_prepare(
    $conn,
    "SELECT created_at
     FROM auth_otps
     WHERE email = ? AND purpose = 'password_reset'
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
        jsonResetResponse(429, [
            "success" => false,
            "message" => "Please wait {$retryAfter}s before requesting a new reset code.",
            "retry_after" => $retryAfter
        ]);
    }
    appdb_stmt_close($cooldownStmt);
}

$otp = str_pad((string) random_int(0, 999999), 6, "0", STR_PAD_LEFT);
$otpHash = password_hash($otp, PASSWORD_DEFAULT);
$expiresAt = gmdate("Y-m-d H:i:s", time() + 600);

$deleteStmt = appdb_prepare($conn, "DELETE FROM auth_otps WHERE email = ? AND purpose = 'password_reset'");
if ($deleteStmt) {
    appdb_stmt_bind_param($deleteStmt, "s", $email);
    appdb_stmt_execute($deleteStmt);
    appdb_stmt_close($deleteStmt);
}

$insertStmt = appdb_prepare(
    $conn,
    "INSERT INTO auth_otps (email, purpose, otp_hash, expires_at)
     VALUES (?, 'password_reset', ?, ?)"
);
if (!$insertStmt) {
    appdb_close($conn);
    jsonResetResponse(500, ["success" => false, "message" => "Failed to create reset code."]);
}

appdb_stmt_bind_param($insertStmt, "sss", $email, $otpHash, $expiresAt);
if (!appdb_stmt_execute($insertStmt)) {
    appdb_stmt_close($insertStmt);
    appdb_close($conn);
    jsonResetResponse(500, ["success" => false, "message" => "Failed to store reset code."]);
}
$insertedResetId = appdb_insert_id($conn);
appdb_stmt_close($insertStmt);

$sendResult = sendOtpEmailWithResend($email, $otp, "reset");
if (!$sendResult["success"]) {
    $cleanupStmt = appdb_prepare($conn, "DELETE FROM auth_otps WHERE otp_id = ?");
    if ($cleanupStmt) {
        appdb_stmt_bind_param($cleanupStmt, "i", $insertedResetId);
        appdb_stmt_execute($cleanupStmt);
        appdb_stmt_close($cleanupStmt);
    }
    appdb_close($conn);
    jsonResetResponse(500, ["success" => false, "message" => $sendResult["error"]]);
}

appdb_close($conn);
jsonResetResponse(200, [
    "success" => true,
    "message" => "Reset code sent to your PUP Webmail. It expires in 10 minutes."
]);
?>
