<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/MarketplaceSchema.php";

header("Content-Type: application/json; charset=UTF-8");

function notificationsJsonResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function notificationTimeAgo(string $utcTimestamp): string
{
    try {
        $dt = new DateTimeImmutable($utcTimestamp, new DateTimeZone("UTC"));
        $now = new DateTimeImmutable("now", new DateTimeZone("UTC"));
        $diff = max(0, $now->getTimestamp() - $dt->getTimestamp());

        if ($diff < 60) {
            return "Just now";
        }
        if ($diff < 3600) {
            $mins = (int) floor($diff / 60);
            return "{$mins}m ago";
        }
        if ($diff < 86400) {
            $hours = (int) floor($diff / 3600);
            return "{$hours}h ago";
        }
        if ($diff < 172800) {
            return "Yesterday";
        }
        if ($diff < 604800) {
            $days = (int) floor($diff / 86400);
            return "{$days}d ago";
        }
        return formatUtcTimestamp($utcTimestamp, "M j, Y");
    } catch (Throwable $e) {
        return formatUtcTimestamp($utcTimestamp, "M j, Y");
    }
}

function notificationUnreadCount(AppDatabaseConnection $conn, int $userId): int
{
    $falseLit = $conn->driver() === "pgsql" ? "FALSE" : "0";
    $stmt = appdb_prepare(
        $conn,
        "SELECT COUNT(*) FROM user_notifications WHERE user_id = ? AND is_read = {$falseLit}"
    );
    if (!$stmt) {
        return 0;
    }
    appdb_stmt_bind_param($stmt, "i", $userId);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return 0;
    }
    $count = 0;
    appdb_stmt_bind_result($stmt, $count);
    appdb_stmt_fetch($stmt);
    appdb_stmt_close($stmt);
    return (int) $count;
}

ensureSessionStarted();
restoreRememberedSession();
ensureMarketplaceFeatureSchema($conn);

if (!isAuthenticated()) {
    appdb_close($conn);
    notificationsJsonResponse(401, ["success" => false, "message" => "Sign in to view notifications."]);
}

$viewerId = (int) $_SESSION["user_id"];
$isPgsql = $conn->driver() === "pgsql";
$trueLit = $isPgsql ? "TRUE" : "1";
$falseLit = $isPgsql ? "FALSE" : "0";

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $limit = filter_var($_GET["limit"] ?? 25, FILTER_VALIDATE_INT);
    if ($limit === false || $limit < 1) {
        $limit = 25;
    }
    $limit = min(50, (int) $limit);

    $stmt = appdb_prepare(
        $conn,
        "SELECT notification_id, type, title, message, link_url, is_read, created_at
         FROM user_notifications
         WHERE user_id = ?
         ORDER BY created_at DESC, notification_id DESC
         LIMIT ?"
    );
    if (!$stmt) {
        error_log("Unable to prepare notifications lookup: " . $conn->error());
        appdb_close($conn);
        notificationsJsonResponse(500, ["success" => false, "message" => "Unable to load notifications."]);
    }

    appdb_stmt_bind_param($stmt, "ii", $viewerId, $limit);
    if (!appdb_stmt_execute($stmt)) {
        error_log("Unable to load notifications: " . appdb_stmt_error($stmt));
        appdb_stmt_close($stmt);
        appdb_close($conn);
        notificationsJsonResponse(500, ["success" => false, "message" => "Unable to load notifications."]);
    }

    $res = appdb_stmt_get_result($stmt);
    $items = [];
    if ($res) {
        while ($row = appdb_fetch_assoc($res)) {
            $rawRead = $row["is_read"] ?? false;
            $isRead = $rawRead === true || $rawRead === 1 || $rawRead === "1" || $rawRead === "t" || $rawRead === "true";
            $createdRaw = (string) ($row["created_at"] ?? "");
            $items[] = [
                "notificationId" => (int) $row["notification_id"],
                "type" => (string) $row["type"],
                "title" => (string) $row["title"],
                "message" => (string) $row["message"],
                "linkUrl" => $row["link_url"] !== null && trim((string) $row["link_url"]) !== ""
                    ? (string) $row["link_url"]
                    : null,
                "isRead" => $isRead,
                "createdAt" => $createdRaw !== "" ? formatUtcTimestamp($createdRaw, "M j, Y · g:i A") : "",
                "timeAgo" => $createdRaw !== "" ? notificationTimeAgo($createdRaw) : "",
            ];
        }
        appdb_free_result($res);
    }
    appdb_stmt_close($stmt);

    $unreadCount = notificationUnreadCount($conn, $viewerId);
    appdb_close($conn);

    notificationsJsonResponse(200, [
        "success" => true,
        "unreadCount" => $unreadCount,
        "notifications" => $items,
    ]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    appdb_close($conn);
    notificationsJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

if (!isValidCsrfToken($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    appdb_close($conn);
    notificationsJsonResponse(419, ["success" => false, "message" => "Refresh the page and try again."]);
}

$contentType = strtolower((string) ($_SERVER["CONTENT_TYPE"] ?? ""));
$payload = str_contains($contentType, "application/json")
    ? (json_decode(file_get_contents("php://input") ?: "", true) ?: [])
    : $_POST;

$action = trim((string) ($payload["action"] ?? ""));

if ($action === "mark_read") {
    $notificationId = filter_var($payload["notification_id"] ?? null, FILTER_VALIDATE_INT);
    if ($notificationId === false || $notificationId < 1) {
        appdb_close($conn);
        notificationsJsonResponse(422, ["success" => false, "message" => "Invalid notification."]);
    }

    $stmt = appdb_prepare(
        $conn,
        "UPDATE user_notifications
         SET is_read = {$trueLit}
         WHERE notification_id = ? AND user_id = ?"
    );
    if (!$stmt) {
        appdb_close($conn);
        notificationsJsonResponse(500, ["success" => false, "message" => "Unable to update notification."]);
    }
    appdb_stmt_bind_param($stmt, "ii", $notificationId, $viewerId);
    appdb_stmt_execute($stmt);
    appdb_stmt_close($stmt);

    $unreadCount = notificationUnreadCount($conn, $viewerId);
    appdb_close($conn);
    notificationsJsonResponse(200, ["success" => true, "unreadCount" => $unreadCount]);
}

if ($action === "mark_all_read") {
    $stmt = appdb_prepare(
        $conn,
        "UPDATE user_notifications
         SET is_read = {$trueLit}
         WHERE user_id = ? AND is_read = {$falseLit}"
    );
    if (!$stmt) {
        appdb_close($conn);
        notificationsJsonResponse(500, ["success" => false, "message" => "Unable to mark notifications as read."]);
    }
    appdb_stmt_bind_param($stmt, "i", $viewerId);
    appdb_stmt_execute($stmt);
    appdb_stmt_close($stmt);
    appdb_close($conn);
    notificationsJsonResponse(200, ["success" => true, "unreadCount" => 0]);
}

if ($action === "delete") {
    $notificationId = filter_var($payload["notification_id"] ?? null, FILTER_VALIDATE_INT);
    if ($notificationId === false || $notificationId < 1) {
        appdb_close($conn);
        notificationsJsonResponse(422, ["success" => false, "message" => "Invalid notification."]);
    }

    $stmt = appdb_prepare(
        $conn,
        "DELETE FROM user_notifications WHERE notification_id = ? AND user_id = ?"
    );
    if (!$stmt) {
        appdb_close($conn);
        notificationsJsonResponse(500, ["success" => false, "message" => "Unable to remove notification."]);
    }
    appdb_stmt_bind_param($stmt, "ii", $notificationId, $viewerId);
    appdb_stmt_execute($stmt);
    appdb_stmt_close($stmt);

    $unreadCount = notificationUnreadCount($conn, $viewerId);
    appdb_close($conn);
    notificationsJsonResponse(200, ["success" => true, "unreadCount" => $unreadCount]);
}

if ($action === "clear_read") {
    $stmt = appdb_prepare(
        $conn,
        "DELETE FROM user_notifications WHERE user_id = ? AND is_read = {$trueLit}"
    );
    if (!$stmt) {
        appdb_close($conn);
        notificationsJsonResponse(500, ["success" => false, "message" => "Unable to clear read notifications."]);
    }
    appdb_stmt_bind_param($stmt, "i", $viewerId);
    appdb_stmt_execute($stmt);
    appdb_stmt_close($stmt);

    $unreadCount = notificationUnreadCount($conn, $viewerId);
    appdb_close($conn);
    notificationsJsonResponse(200, ["success" => true, "unreadCount" => $unreadCount]);
}

appdb_close($conn);
notificationsJsonResponse(422, ["success" => false, "message" => "Invalid notification action."]);
