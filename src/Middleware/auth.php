<?php
/* Authentication & session helpers for IskoFinds */

function ensureSessionStarted(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        if (!class_exists("\\App\\Core\\DatabaseSessionHandler")) {
            $dbFile = __DIR__ . "/../Core/Database.php";
            $handlerFile = __DIR__ . "/../Core/DatabaseSessionHandler.php";
            if (is_file($dbFile)) {
                require_once $dbFile;
            }
            if (is_file($handlerFile)) {
                require_once $handlerFile;
            }
        }
        if (class_exists("\\App\\Core\\DatabaseSessionHandler")) {
            \App\Core\DatabaseSessionHandler::registerIfNeeded();
        }
        session_start();
    }
}

function csrfToken(): string
{
    ensureSessionStarted();

    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    }

    return $_SESSION["csrf_token"];
}

function isValidCsrfToken(?string $candidate): bool
{
    ensureSessionStarted();

    return isset($_SESSION["csrf_token"]) &&
        is_string($candidate) &&
        hash_equals($_SESSION["csrf_token"], $candidate);
}

function rememberDatabaseConnection(): AppDatabaseConnection
{
    global $conn;

    $needsConnection = !isset($conn) || !($conn instanceof AppDatabaseConnection);
    if ($needsConnection) {
        require __DIR__ . "/../../config/database.php";
    }

    return $conn;
}

function rememberCookieOptions(int $expires): array
{
    return [
        "expires" => $expires,
        "path" => "/",
        "secure" => !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off",
        "httponly" => true,
        "samesite" => "Lax"
    ];
}

function forgetRememberedLogin(AppDatabaseConnection $connection): bool
{
    if (!isset($_COOKIE["pupmarket_remember"])) {
        return true;
    }

    $cookieValue = (string) $_COOKIE["pupmarket_remember"];
    $parts = explode(":", $cookieValue, 2);
    $success = true;

    if (isset($parts[0]) && preg_match('/^[a-f0-9]{32}$/', $parts[0])) {
        $stmt = appdb_prepare($connection, "DELETE FROM remember_tokens WHERE selector = ?");
        if (!$stmt) {
            error_log("Unable to prepare remember-token revocation.");
            $success = false;
        } else {
            appdb_stmt_bind_param($stmt, "s", $parts[0]);
            if (!appdb_stmt_execute($stmt)) {
                error_log("Unable to revoke remember token: " . appdb_stmt_error($stmt));
                $success = false;
            }
            appdb_stmt_close($stmt);
        }
    }

    if (!setcookie("pupmarket_remember", "", rememberCookieOptions(time() - 3600))) {
        error_log("Unable to clear the remember-me cookie.");
        $success = false;
    }
    unset($_COOKIE["pupmarket_remember"]);

    return $success;
}

function issueRememberedLogin(AppDatabaseConnection $connection, int $userId): bool
{
    if (!forgetRememberedLogin($connection)) {
        return false;
    }

    $selector = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));
    $tokenHash = hash("sha256", $validator);
    $expiresAt = gmdate("Y-m-d H:i:s", time() + (30 * 24 * 60 * 60));

    $stmt = appdb_prepare(
        $connection,
        "INSERT INTO remember_tokens (selector, token_hash, user_id, expires_at)
         VALUES (?, ?, ?, ?)"
    );
    if (!$stmt) {
        error_log("Unable to prepare remember-token creation.");
        return false;
    }

    appdb_stmt_bind_param($stmt, "ssis", $selector, $tokenHash, $userId, $expiresAt);
    if (!appdb_stmt_execute($stmt)) {
        error_log("Unable to create remember token: " . appdb_stmt_error($stmt));
        appdb_stmt_close($stmt);
        return false;
    }
    appdb_stmt_close($stmt);

    $cookieValue = $selector . ":" . $validator;
    if (!setcookie("pupmarket_remember", $cookieValue, rememberCookieOptions(time() + (30 * 24 * 60 * 60)))) {
        error_log("Unable to set the remember-me cookie.");
        $deleteStmt = appdb_prepare($connection, "DELETE FROM remember_tokens WHERE selector = ?");
        if ($deleteStmt) {
            appdb_stmt_bind_param($deleteStmt, "s", $selector);
            appdb_stmt_execute($deleteStmt);
            appdb_stmt_close($deleteStmt);
        } else {
            error_log("Unable to remove a remember token after cookie creation failed.");
        }
        return false;
    }

    $_COOKIE["pupmarket_remember"] = $cookieValue;
    return true;
}

function restoreRememberedSession(): void
{
    ensureSessionStarted();

    if (isset($_SESSION["user_id"]) || !isset($_COOKIE["pupmarket_remember"])) {
        return;
    }

    $parts = explode(":", (string) $_COOKIE["pupmarket_remember"], 2);
    if (
        count($parts) !== 2 ||
        !preg_match('/^[a-f0-9]{32}$/', $parts[0]) ||
        !preg_match('/^[a-f0-9]{64}$/', $parts[1])
    ) {
        if (!setcookie("pupmarket_remember", "", rememberCookieOptions(time() - 3600))) {
            error_log("Unable to clear a malformed remember-me cookie.");
        }
        unset($_COOKIE["pupmarket_remember"]);
        return;
    }

    $connection = rememberDatabaseConnection();
    $stmt = appdb_prepare(
        $connection,
        "SELECT rt.user_id, rt.token_hash, u.full_name, u.username, u.is_suspended
         FROM remember_tokens rt
         INNER JOIN users u ON u.user_id = rt.user_id
         WHERE rt.selector = ? AND rt.expires_at > CURRENT_TIMESTAMP
         LIMIT 1"
    );
    if (!$stmt) {
        error_log("Unable to prepare remember-token lookup.");
        return;
    }

    appdb_stmt_bind_param($stmt, "s", $parts[0]);
    if (!appdb_stmt_execute($stmt)) {
        error_log("Unable to look up remember token: " . appdb_stmt_error($stmt));
        appdb_stmt_close($stmt);
        return;
    }

    $userId = 0;
    $tokenHash = "";
    $fullName = "";
    $username = "";
    $isSuspended = false;
    appdb_stmt_bind_result($stmt, $userId, $tokenHash, $fullName, $username, $isSuspended);
    $found = appdb_stmt_fetch($stmt);
    appdb_stmt_close($stmt);

    $suspended = $isSuspended === true || $isSuspended === 1 || $isSuspended === "1" || $isSuspended === "t" || $isSuspended === "true";
    if (!$found || $suspended || !hash_equals($tokenHash, hash("sha256", $parts[1]))) {
        if (!forgetRememberedLogin($connection)) {
            error_log("Unable to clear an invalid remember token.");
        }
        return;
    }

    session_regenerate_id(true);
    $_SESSION["user_id"] = $userId;
    $_SESSION["full_name"] = $fullName;
    $_SESSION["username"] = $username;

    if (!issueRememberedLogin($connection, (int) $userId)) {
        error_log("Remember token rotation failed; the current session remains authenticated.");
    }
}

function isUserSuspended(AppDatabaseConnection $connection, int $userId): bool
{
    static $suspendedByUser = [];
    if ($userId < 1) {
        return false;
    }
    if (array_key_exists($userId, $suspendedByUser)) {
        return $suspendedByUser[$userId];
    }

    $stmt = appdb_prepare($connection, "SELECT is_suspended FROM users WHERE user_id = ? LIMIT 1");
    if (!$stmt) {
        return false;
    }
    appdb_stmt_bind_param($stmt, "i", $userId);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return false;
    }
    $val = false;
    appdb_stmt_bind_result($stmt, $val);
    $found = appdb_stmt_fetch($stmt);
    appdb_stmt_close($stmt);

    $suspendedByUser[$userId] = $found &&
        ($val === true || $val === 1 || $val === "1" || $val === "t" || $val === "true");
    return $suspendedByUser[$userId];
}

function isAuthenticated(): bool
{
    restoreRememberedSession();
    if (!isset($_SESSION["user_id"])) {
        return false;
    }

    $connection = rememberDatabaseConnection();
    if (isUserSuspended($connection, (int) $_SESSION["user_id"])) {
        forgetRememberedLogin($connection);
        $_SESSION = [];
        return false;
    }

    return true;
}

function isAdmin(): bool
{
    if (!isAuthenticated()) {
        return false;
    }

    static $adminStatusByUser = [];
    $userId = (int) $_SESSION["user_id"];
    if (array_key_exists($userId, $adminStatusByUser)) {
        return $adminStatusByUser[$userId];
    }

    $cacheTtl = 300;
    if (
        isset($_SESSION["_admin_cache_uid"], $_SESSION["_admin_cache_val"], $_SESSION["_admin_cache_at"]) &&
        (int) $_SESSION["_admin_cache_uid"] === $userId &&
        (time() - (int) $_SESSION["_admin_cache_at"]) < $cacheTtl
    ) {
        $adminStatusByUser[$userId] = (bool) $_SESSION["_admin_cache_val"];
        return $adminStatusByUser[$userId];
    }

    $connection = rememberDatabaseConnection();
    $stmt = appdb_prepare(
        $connection,
        "SELECT is_admin FROM users WHERE user_id = ? LIMIT 1"
    );
    if (!$stmt) {
        error_log("Unable to prepare administrator access check.");
        return false;
    }

    appdb_stmt_bind_param($stmt, "i", $userId);
    if (!appdb_stmt_execute($stmt)) {
        error_log("Unable to check administrator access: " . appdb_stmt_error($stmt));
        appdb_stmt_close($stmt);
        return false;
    }

    $isAdmin = 0;
    appdb_stmt_bind_result($stmt, $isAdmin);
    $found = appdb_stmt_fetch($stmt);
    appdb_stmt_close($stmt);
    $adminStatusByUser[$userId] = $found &&
        ($isAdmin === true || $isAdmin === 1 || $isAdmin === "1" || $isAdmin === "t" || $isAdmin === "true");

    $_SESSION["_admin_cache_uid"] = $userId;
    $_SESSION["_admin_cache_val"] = $adminStatusByUser[$userId];
    $_SESSION["_admin_cache_at"] = time();

    return $adminStatusByUser[$userId];
}

function requireAuth(string $redirectTo = "login.php"): void
{
    if (!isAuthenticated()) {
        header("Location: " . $redirectTo);
        exit;
    }
}

function requireAdmin(): void
{
    if (!isAdmin()) {
        http_response_code(403);
        exit("Administrator access required.");
    }
}

function guestOnly(string $redirectTo = "index.php"): void
{
    if (isAuthenticated()) {
        header("Location: " . $redirectTo);
        exit;
    }
}
?>
