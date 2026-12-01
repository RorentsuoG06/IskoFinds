<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/MarketplaceSchema.php";
require_once __DIR__ . "/../../src/Services/ChatSafetyService.php";

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, private");

function chatSafetyJsonResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function chatSafetyBindParams(AppDatabaseStatement $statement, string $types, array &$params): bool
{
    if ($types === "") {
        return true;
    }

    $arguments = [$types];
    foreach ($params as &$param) {
        $arguments[] = &$param;
    }
    unset($param);

    return call_user_func_array([$statement, "bind_param"], $arguments);
}

ensureSessionStarted();
restoreRememberedSession();
ensureChatSafetySchema($conn);

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    if (!isAuthenticated()) {
        appdb_close($conn);
        chatSafetyJsonResponse(401, ["success" => false, "message" => "Sign in to access chat safety settings."]);
    }

    $action = (string) ($_GET["action"] ?? "status");
    $userId = (int) $_SESSION["user_id"];

    if ($action === "status") {
        $blockedUsers = getBlockedUsersForUser($conn, $userId);
        $blockedByNexconnIds = getBlockedByNexconnIds($conn, $userId);
        appdb_close($conn);
        chatSafetyJsonResponse(200, [
            "success" => true,
            "blockedUsers" => $blockedUsers,
            "blockedByNexconnIds" => $blockedByNexconnIds,
            "rules" => chatProfanityRules(),
        ]);
    }

    if ($action === "flags") {
        if (!isAdmin()) {
            appdb_close($conn);
            chatSafetyJsonResponse(403, ["success" => false, "message" => "Administrator access required."]);
        }

        $status = (string) ($_GET["status"] ?? "pending");
        $page = filter_var($_GET["page"] ?? 1, FILTER_VALIDATE_INT);
        $allowedStatuses = ["pending", "reviewed", "dismissed", "actioned"];
        if (($status !== "all" && !in_array($status, $allowedStatuses, true)) || $page === false || $page < 1) {
            appdb_close($conn);
            chatSafetyJsonResponse(422, ["success" => false, "message" => "Invalid flagged message filter or page."]);
        }

        $filterSql = $status === "all" ? "" : " WHERE status = ?";
        $countStmt = appdb_prepare($conn, "SELECT COUNT(*) FROM chat_flagged_messages" . $filterSql);
        $countParams = $status === "all" ? [] : [$status];
        $countTypes = $status === "all" ? "" : "s";
        if (
            !$countStmt ||
            !chatSafetyBindParams($countStmt, $countTypes, $countParams) ||
            !appdb_stmt_execute($countStmt)
        ) {
            if ($countStmt) {
                appdb_stmt_close($countStmt);
            }
            appdb_close($conn);
            chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to load flagged messages."]);
        }

        $total = 0;
        appdb_stmt_bind_result($countStmt, $total);
        appdb_stmt_fetch($countStmt);
        appdb_stmt_close($countStmt);

        $perPage = 20;
        $total = (int) $total;
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $keywordsExpr = $conn->driver() === "pgsql"
            ? "COALESCE((SELECT STRING_AGG(k.keyword, ', ' ORDER BY k.keyword)
                         FROM chat_flag_keywords fk
                         INNER JOIN moderation_keywords k ON k.keyword_id = fk.keyword_id
                         WHERE fk.flag_id = f.flag_id), '')"
            : "COALESCE((SELECT GROUP_CONCAT(k.keyword ORDER BY k.keyword SEPARATOR ', ')
                         FROM chat_flag_keywords fk
                         INNER JOIN moderation_keywords k ON k.keyword_id = fk.keyword_id
                         WHERE fk.flag_id = f.flag_id), '')";

        $query = "SELECT f.flag_id, f.sender_user_id, f.recipient_user_id, f.channel_id,
                         f.message_text, {$keywordsExpr} AS matched_keywords, f.severity, f.direction,
                         f.status, f.moderator_note, f.created_at,
                         sender.username AS sender_username, sender.full_name AS sender_full_name,
                         recipient.username AS recipient_username
                  FROM chat_flagged_messages f
                  INNER JOIN users sender ON sender.user_id = f.sender_user_id
                  LEFT JOIN users recipient ON recipient.user_id = f.recipient_user_id"
            . ($status === "all" ? "" : " WHERE f.status = ?") .
            " ORDER BY (f.status = 'pending') DESC, f.created_at DESC, f.flag_id DESC
              LIMIT ? OFFSET ?";

        $stmt = appdb_prepare($conn, $query);
        $params = $status === "all" ? [$perPage, $offset] : [$status, $perPage, $offset];
        $types = $status === "all" ? "ii" : "sii";
        if (!$stmt || !chatSafetyBindParams($stmt, $types, $params) || !appdb_stmt_execute($stmt)) {
            if ($stmt) {
                appdb_stmt_close($stmt);
            }
            appdb_close($conn);
            chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to load flagged messages."]);
        }

        $result = appdb_stmt_get_result($stmt);
        if (!$result) {
            appdb_stmt_close($stmt);
            appdb_close($conn);
            chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to load flagged messages."]);
        }

        $flags = [];
        while ($row = appdb_fetch_assoc($result)) {
            $row["flag_id"] = (int) $row["flag_id"];
            $row["sender_user_id"] = (int) $row["sender_user_id"];
            $row["recipient_user_id"] = $row["recipient_user_id"] === null ? null : (int) $row["recipient_user_id"];
            $flags[] = $row;
        }

        appdb_free_result($result);
        appdb_stmt_close($stmt);
        appdb_close($conn);
        chatSafetyJsonResponse(200, [
            "success" => true,
            "flags" => $flags,
            "pagination" => [
                "page" => $page,
                "perPage" => $perPage,
                "total" => $total,
                "totalPages" => $totalPages,
            ],
        ]);
    }

    appdb_close($conn);
    chatSafetyJsonResponse(400, ["success" => false, "message" => "Invalid chat safety query."]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    appdb_close($conn);
    chatSafetyJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

if (!isAuthenticated()) {
    appdb_close($conn);
    chatSafetyJsonResponse(401, ["success" => false, "message" => "Sign in to continue."]);
}

if (!isValidCsrfToken($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    appdb_close($conn);
    chatSafetyJsonResponse(419, ["success" => false, "message" => "Refresh the page and try again."]);
}

$contentType = (string) ($_SERVER["CONTENT_TYPE"] ?? "");
$payload = [];
if (str_contains(strtolower($contentType), "application/json")) {
    $decoded = json_decode(file_get_contents("php://input") ?: "", true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
} else {
    $payload = $_POST;
}

$action = (string) ($payload["action"] ?? "");
$userId = (int) $_SESSION["user_id"];

if ($action === "block" || $action === "unblock") {
    $targetUserId = filter_var($payload["blocked_user_id"] ?? null, FILTER_VALIDATE_INT);
    $peerNexconnId = trim((string) ($payload["peer_nexconn_id"] ?? ""));
    if (($targetUserId === false || $targetUserId < 1) && $peerNexconnId !== "") {
        $targetUserId = resolveUserIdByNexconnId($conn, $peerNexconnId);
    }

    if (!$targetUserId || (int) $targetUserId < 1) {
        appdb_close($conn);
        chatSafetyJsonResponse(422, ["success" => false, "message" => "Invalid user specified."]);
    }

    $targetUserId = (int) $targetUserId;
    if ($targetUserId === $userId) {
        appdb_close($conn);
        chatSafetyJsonResponse(422, ["success" => false, "message" => "You cannot block yourself."]);
    }

    if ($action === "block") {
        $reason = trim((string) ($payload["reason"] ?? ""));
        if (mb_strlen($reason, "UTF-8") > 255) {
            $reason = mb_substr($reason, 0, 255, "UTF-8");
        }
        $reasonValue = $reason === "" ? null : $reason;

        $existsStmt = appdb_prepare(
            $conn,
            "SELECT block_id FROM chat_user_blocks WHERE blocker_user_id = ? AND blocked_user_id = ? LIMIT 1"
        );
        if (!$existsStmt) {
            appdb_close($conn);
            chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to block user."]);
        }
        appdb_stmt_bind_param($existsStmt, "ii", $userId, $targetUserId);
        appdb_stmt_execute($existsStmt);
        appdb_stmt_store_result($existsStmt);
        $alreadyBlocked = appdb_stmt_num_rows($existsStmt) > 0;
        appdb_stmt_close($existsStmt);

        if (!$alreadyBlocked) {
            $insertStmt = appdb_prepare(
                $conn,
                "INSERT INTO chat_user_blocks (blocker_user_id, blocked_user_id, reason) VALUES (?, ?, ?)"
            );
            if (!$insertStmt) {
                appdb_close($conn);
                chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to block user."]);
            }
            appdb_stmt_bind_param($insertStmt, "iis", $userId, $targetUserId, $reasonValue);
            if (!appdb_stmt_execute($insertStmt)) {
                appdb_stmt_close($insertStmt);
                appdb_close($conn);
                chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to block user."]);
            }
            appdb_stmt_close($insertStmt);
        }

        $blockedUsers = getBlockedUsersForUser($conn, $userId);
        appdb_close($conn);
        chatSafetyJsonResponse(200, [
            "success" => true,
            "blockedUsers" => $blockedUsers,
            "message" => "User has been blocked.",
        ]);
    }

    $deleteStmt = appdb_prepare(
        $conn,
        "DELETE FROM chat_user_blocks WHERE blocker_user_id = ? AND blocked_user_id = ?"
    );
    if (!$deleteStmt) {
        appdb_close($conn);
        chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to unblock user."]);
    }
    appdb_stmt_bind_param($deleteStmt, "ii", $userId, $targetUserId);
    if (!appdb_stmt_execute($deleteStmt)) {
        appdb_stmt_close($deleteStmt);
        appdb_close($conn);
        chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to unblock user."]);
    }
    appdb_stmt_close($deleteStmt);

    $blockedUsers = getBlockedUsersForUser($conn, $userId);
    appdb_close($conn);
    chatSafetyJsonResponse(200, [
        "success" => true,
        "blockedUsers" => $blockedUsers,
        "message" => "User has been unblocked.",
    ]);
}

if ($action === "flag_check") {
    $messageText = trim((string) ($payload["message_text"] ?? ""));
    $direction = (string) ($payload["direction"] ?? "outgoing");
    $channelId = trim((string) ($payload["channel_id"] ?? ""));
    $peerNexconnId = trim((string) ($payload["peer_nexconn_id"] ?? ""));

    if ($messageText === "" || mb_strlen($messageText, "UTF-8") > 4000) {
        appdb_close($conn);
        chatSafetyJsonResponse(422, ["success" => false, "message" => "Invalid message content."]);
    }
    if (!in_array($direction, ["outgoing", "incoming"], true)) {
        $direction = "outgoing";
    }

    $evaluation = evaluateChatMessage($messageText);
    if (!$evaluation["flagged"]) {
        appdb_close($conn);
        chatSafetyJsonResponse(200, [
            "success" => true,
            "flagged" => false,
            "matched" => [],
            "severity" => "low",
        ]);
    }

    $peerUserId = $peerNexconnId !== "" ? resolveUserIdByNexconnId($conn, $peerNexconnId) : null;
    $senderUserId = $direction === "incoming" && $peerUserId !== null ? $peerUserId : $userId;
    $recipientUserId = $direction === "incoming" ? $userId : $peerUserId;
    $matchedStr = mb_substr(implode(", ", $evaluation["matched"]), 0, 500, "UTF-8");
    $channelValue = $channelId === "" ? null : mb_substr($channelId, 0, 128, "UTF-8");

    // Avoid duplicate flags for the exact same sender/message within a short window.
    $dupStmt = appdb_prepare(
        $conn,
        "SELECT flag_id FROM chat_flagged_messages
         WHERE sender_user_id = ? AND message_text = ? AND status = 'pending'
         LIMIT 1"
    );
    $alreadyFlagged = false;
    if ($dupStmt) {
        appdb_stmt_bind_param($dupStmt, "is", $senderUserId, $messageText);
        if (appdb_stmt_execute($dupStmt)) {
            appdb_stmt_store_result($dupStmt);
            $alreadyFlagged = appdb_stmt_num_rows($dupStmt) > 0;
        }
        appdb_stmt_close($dupStmt);
    }

    $flagId = null;
    if (!$alreadyFlagged) {
        $insertStmt = appdb_prepare(
            $conn,
            "INSERT INTO chat_flagged_messages
                (sender_user_id, recipient_user_id, channel_id, message_text, severity, direction)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        if (!$insertStmt) {
            appdb_close($conn);
            chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to record flagged message."]);
        }

        appdb_stmt_bind_param(
            $insertStmt,
            "iissss",
            $senderUserId,
            $recipientUserId,
            $channelValue,
            $messageText,
            $evaluation["severity"],
            $direction
        );
        if (!appdb_stmt_execute($insertStmt)) {
            appdb_stmt_close($insertStmt);
            appdb_close($conn);
            chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to record flagged message."]);
        }
        $flagId = (int) appdb_insert_id($conn);
        appdb_stmt_close($insertStmt);

        if ($flagId > 0) {
            $kwUpsertSql = $conn->driver() === "pgsql"
                ? "INSERT INTO moderation_keywords (keyword, severity) VALUES (?, ?) ON CONFLICT (keyword) DO NOTHING"
                : "INSERT IGNORE INTO moderation_keywords (keyword, severity) VALUES (?, ?)";
            $kwLinkSql = $conn->driver() === "pgsql"
                ? "INSERT INTO chat_flag_keywords (flag_id, keyword_id) VALUES (?, ?) ON CONFLICT DO NOTHING"
                : "INSERT IGNORE INTO chat_flag_keywords (flag_id, keyword_id) VALUES (?, ?)";

            foreach ($evaluation["matched"] as $rawKw) {
                $kw = mb_strtolower(trim((string) $rawKw), "UTF-8");
                if ($kw === "") {
                    continue;
                }
                $kwInsert = appdb_prepare($conn, $kwUpsertSql);
                if ($kwInsert) {
                    appdb_stmt_bind_param($kwInsert, "ss", $kw, $evaluation["severity"]);
                    appdb_stmt_execute($kwInsert);
                    appdb_stmt_close($kwInsert);
                }

                $kwLookup = appdb_prepare($conn, "SELECT keyword_id FROM moderation_keywords WHERE keyword = ? LIMIT 1");
                if ($kwLookup) {
                    $keywordId = 0;
                    appdb_stmt_bind_param($kwLookup, "s", $kw);
                    if (appdb_stmt_execute($kwLookup)) {
                        appdb_stmt_bind_result($kwLookup, $keywordId);
                        if (appdb_stmt_fetch($kwLookup) && (int) $keywordId > 0) {
                            appdb_stmt_close($kwLookup);
                            $kwLink = appdb_prepare($conn, $kwLinkSql);
                            if ($kwLink) {
                                $kid = (int) $keywordId;
                                appdb_stmt_bind_param($kwLink, "ii", $flagId, $kid);
                                appdb_stmt_execute($kwLink);
                                appdb_stmt_close($kwLink);
                            }
                            continue;
                        }
                    }
                    appdb_stmt_close($kwLookup);
                }
            }
        }
    }

    appdb_close($conn);
    chatSafetyJsonResponse(200, [
        "success" => true,
        "flagged" => true,
        "flagId" => $flagId,
        "matched" => $evaluation["matched"],
        "severity" => $evaluation["severity"],
    ]);
}

if ($action === "review_flag") {
    if (!isAdmin()) {
        appdb_close($conn);
        chatSafetyJsonResponse(403, ["success" => false, "message" => "Administrator access required."]);
    }

    $flagId = filter_var($payload["flag_id"] ?? null, FILTER_VALIDATE_INT);
    $status = (string) ($payload["status"] ?? "");
    $moderatorNote = trim((string) ($payload["moderator_note"] ?? ""));
    $allowedStatuses = ["pending", "reviewed", "dismissed", "actioned"];
    if (
        $flagId === false ||
        $flagId < 1 ||
        !in_array($status, $allowedStatuses, true) ||
        strlen($moderatorNote) > 8000 ||
        preg_match('//u', $moderatorNote) !== 1
    ) {
        appdb_close($conn);
        chatSafetyJsonResponse(422, ["success" => false, "message" => "Check the flagged message status and note."]);
    }

    $stmt = appdb_prepare(
        $conn,
        "UPDATE chat_flagged_messages
         SET status = ?, moderator_user_id = ?, moderator_note = ?,
             reviewed_at = CASE WHEN ? = 'pending' THEN NULL ELSE CURRENT_TIMESTAMP END
         WHERE flag_id = ?"
    );
    if (!$stmt) {
        appdb_close($conn);
        chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to update flagged message."]);
    }

    appdb_stmt_bind_param($stmt, "sissi", $status, $userId, $moderatorNote, $status, $flagId);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        appdb_close($conn);
        chatSafetyJsonResponse(500, ["success" => false, "message" => "Unable to update flagged message."]);
    }
    appdb_stmt_close($stmt);
    appdb_close($conn);
    chatSafetyJsonResponse(200, ["success" => true, "flagId" => (int) $flagId]);
}

appdb_close($conn);
chatSafetyJsonResponse(422, ["success" => false, "message" => "Invalid chat safety action."]);
