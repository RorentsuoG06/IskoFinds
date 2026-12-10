<?php

function nexconnUserId(AppDatabaseConnection $connection, int $userId): ?string
{
    $selectStmt = appdb_prepare(
        $connection,
        "SELECT nexconn_user_id FROM users WHERE user_id = ? LIMIT 1"
    );
    if (!$selectStmt) {
        error_log("Unable to prepare Nexconn identity lookup.");
        return null;
    }

    appdb_stmt_bind_param($selectStmt, "i", $userId);
    if (!appdb_stmt_execute($selectStmt)) {
        error_log("Unable to look up Nexconn identity: " . appdb_stmt_error($selectStmt));
        appdb_stmt_close($selectStmt);
        return null;
    }

    $nexconnUserId = null;
    appdb_stmt_bind_result($selectStmt, $nexconnUserId);
    $found = appdb_stmt_fetch($selectStmt);
    appdb_stmt_close($selectStmt);

    if (!$found) {
        return null;
    }
    if (is_string($nexconnUserId) && preg_match('/^[a-f0-9]{32}$/', $nexconnUserId)) {
        return $nexconnUserId;
    }
    if ($nexconnUserId !== null && $nexconnUserId !== "") {
        error_log("Stored Nexconn identity has an invalid format.");
        return null;
    }

    $updateStmt = appdb_prepare(
        $connection,
        "UPDATE users
         SET nexconn_user_id = ?
         WHERE user_id = ? AND (nexconn_user_id IS NULL OR nexconn_user_id = '')"
    );
    if (!$updateStmt) {
        error_log("Unable to prepare Nexconn identity creation.");
        return null;
    }

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $candidate = bin2hex(random_bytes(16));
        appdb_stmt_bind_param($updateStmt, "si", $candidate, $userId);
        if (!appdb_stmt_execute($updateStmt)) {
            error_log("Unable to save Nexconn identity: " . appdb_stmt_error($updateStmt));
            appdb_stmt_close($updateStmt);
            return null;
        }

        if (appdb_stmt_affected_rows($updateStmt) > 0) {
            appdb_stmt_close($updateStmt);
            return $candidate;
        }

        appdb_stmt_close($updateStmt);
        return nexconnUserId($connection, $userId);
    }

    appdb_stmt_close($updateStmt);
    error_log("Unable to allocate a unique Nexconn identity.");
    return null;
}

function nexconnDisplayName(string $name): string
{
    $characters = preg_split('//u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($characters) || $characters === []) {
        return "IskoFinds Student";
    }

    return implode("", array_slice($characters, 0, 64));
}

/**
 * Ensures a user ID is registered on Nexconn by issuing a server-side token.
 * Needed so admins can deliver a direct chat warning even if the user has never opened Chats.
 */
function nexconnEnsureUserRegistered(string $nexconnUserId, string $displayName): bool
{
    if (!preg_match('/^[a-f0-9]{32}$/', $nexconnUserId) || !function_exists("curl_init")) {
        return false;
    }

    $appKey = function_exists("env") ? trim((string) env("NEXCONN_APP_KEY", "")) : "";
    $appSecret = function_exists("env") ? trim((string) env("NEXCONN_APP_SECRET", "")) : "";
    $region = strtoupper(function_exists("env") ? trim((string) env("NEXCONN_REGION", "SG")) : "SG");
    $regions = [
        "SG" => "https://api.sg-light-api.com",
        "NA" => "https://api.us-light-api.com",
        "SA" => "https://api.sau-light-api.com",
    ];
    if ($appKey === "" || $appSecret === "" || !isset($regions[$region])) {
        return false;
    }

    $nonce = bin2hex(random_bytes(9));
    $timestamp = (string) floor(microtime(true) * 1000);
    $signature = sha1($appSecret . $nonce . $timestamp);
    $requestId = bin2hex(random_bytes(16));
    $payload = json_encode([
        "userId" => $nexconnUserId,
        "name" => nexconnDisplayName($displayName),
    ]);
    if ($payload === false) {
        return false;
    }

    $curl = curl_init($regions[$region] . "/v4/auth/access-token/issue");
    if ($curl === false) {
        return false;
    }

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => [
            "App-Key: " . $appKey,
            "Nonce: " . $nonce,
            "Timestamp: " . $timestamp,
            "Signature: " . $signature,
            "X-Request-ID: " . $requestId,
            "Content-Type: application/json",
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $responseBody = curl_exec($curl);
    $httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if (!is_string($responseBody) || $httpStatus < 200 || $httpStatus >= 300) {
        return false;
    }
    $decoded = json_decode($responseBody, true);
    return is_array($decoded) && (int) ($decoded["code"] ?? -1) === 0;
}
