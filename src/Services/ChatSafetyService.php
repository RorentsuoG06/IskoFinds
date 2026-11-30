<?php
declare(strict_types=1);

/**
 * Provides chat user-blocking lookups and keyword/profanity auto-flagging.
 */

function chatProfanityRules(): array
{
    return [
        "high" => [
            "putangina",
            "putang ina",
            "tangina",
            "pota",
            "puta",
            "fuck",
            "fucker",
            "motherfucker",
            "kill yourself",
            "kys",
            "nigger",
            "faggot",
        ],
        "medium" => [
            "gago",
            "tanga",
            "bobo",
            "ulol",
            "tarantado",
            "pakyu",
            "kupal",
            "hinayupak",
            "shit",
            "bullshit",
            "bitch",
            "asshole",
            "bastard",
            "dick",
            "pussy",
            "slut",
            "whore",
            "idiot",
            "moron",
        ],
        "low" => [
            "scam",
            "scammer",
            "bogus buyer",
            "joy miner",
            "send first",
            "gcash first",
            "pay first",
            "wire transfer",
            "crypto",
            "telegram",
            "whatsapp",
        ],
    ];
}

function normalizeChatTextForMatching(string $text): string
{
    $lower = mb_strtolower($text, "UTF-8");
    $leet = strtr($lower, [
        "@" => "a",
        "0" => "o",
        "1" => "i",
        "3" => "e",
        "4" => "a",
        "5" => "s",
        "\$" => "s",
        "7" => "t",
    ]);
    $collapsed = preg_replace('/[^\p{L}\p{N}\s]+/u', " ", $leet);
    return trim((string) preg_replace('/\s+/u', " ", (string) $collapsed));
}

function evaluateChatMessage(string $text): array
{
    $rawLower = mb_strtolower(trim($text), "UTF-8");
    $normalized = normalizeChatTextForMatching($text);
    if ($rawLower === "" && $normalized === "") {
        return ["flagged" => false, "matched" => [], "severity" => "low"];
    }

    $matched = [];
    $severityOrder = ["low" => 1, "medium" => 2, "high" => 3];
    $highestSeverity = "low";

    foreach (chatProfanityRules() as $severity => $keywords) {
        foreach ($keywords as $keyword) {
            $pattern = '/\b' . preg_quote($keyword, '/') . '\b/iu';
            if (
                preg_match($pattern, $rawLower) === 1 ||
                ($normalized !== "" && preg_match($pattern, $normalized) === 1)
            ) {
                if (!in_array($keyword, $matched, true)) {
                    $matched[] = $keyword;
                }
                if ($severityOrder[$severity] > $severityOrder[$highestSeverity]) {
                    $highestSeverity = $severity;
                }
            }
        }
    }

    return [
        "flagged" => $matched !== [],
        "matched" => $matched,
        "severity" => $highestSeverity,
    ];
}

function resolveUserIdByNexconnId(AppDatabaseConnection $conn, string $nexconnUserId): ?int
{
    if (!preg_match('/^[a-f0-9]{32}$/', $nexconnUserId)) {
        return null;
    }

    $stmt = appdb_prepare(
        $conn,
        "SELECT user_id FROM users WHERE nexconn_user_id = ? LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }

    appdb_stmt_bind_param($stmt, "s", $nexconnUserId);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return null;
    }

    $userId = 0;
    appdb_stmt_bind_result($stmt, $userId);
    $found = appdb_stmt_fetch($stmt);
    appdb_stmt_close($stmt);

    return $found ? (int) $userId : null;
}

function isChatBlockedBetween(AppDatabaseConnection $conn, int $userA, int $userB): bool
{
    if ($userA < 1 || $userB < 1 || $userA === $userB) {
        return false;
    }

    $stmt = appdb_prepare(
        $conn,
        "SELECT 1
         FROM chat_user_blocks
         WHERE (blocker_user_id = ? AND blocked_user_id = ?)
            OR (blocker_user_id = ? AND blocked_user_id = ?)
         LIMIT 1"
    );
    if (!$stmt) {
        return false;
    }

    appdb_stmt_bind_param($stmt, "iiii", $userA, $userB, $userB, $userA);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return false;
    }

    appdb_stmt_store_result($stmt);
    $blocked = appdb_stmt_num_rows($stmt) > 0;
    appdb_stmt_close($stmt);

    return $blocked;
}

function getBlockedUsersForUser(AppDatabaseConnection $conn, int $userId): array
{
    $stmt = appdb_prepare(
        $conn,
        "SELECT b.blocked_user_id, b.reason, b.created_at,
                u.username, u.full_name, u.nexconn_user_id
         FROM chat_user_blocks b
         INNER JOIN users u ON u.user_id = b.blocked_user_id
         WHERE b.blocker_user_id = ?
         ORDER BY b.created_at DESC, b.block_id DESC"
    );
    if (!$stmt) {
        return [];
    }

    appdb_stmt_bind_param($stmt, "i", $userId);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return [];
    }

    $result = appdb_stmt_get_result($stmt);
    if (!$result) {
        appdb_stmt_close($stmt);
        return [];
    }

    $blocked = [];
    while ($row = appdb_fetch_assoc($result)) {
        $blocked[] = [
            "userId" => (int) $row["blocked_user_id"],
            "nexconnUserId" => (string) ($row["nexconn_user_id"] ?? ""),
            "username" => (string) $row["username"],
            "fullName" => (string) $row["full_name"],
            "reason" => $row["reason"] === null ? null : (string) $row["reason"],
            "createdAt" => (string) $row["created_at"],
        ];
    }

    appdb_free_result($result);
    appdb_stmt_close($stmt);
    return $blocked;
}

function getBlockedByNexconnIds(AppDatabaseConnection $conn, int $userId): array
{
    $stmt = appdb_prepare(
        $conn,
        "SELECT u.nexconn_user_id
         FROM chat_user_blocks b
         INNER JOIN users u ON u.user_id = b.blocker_user_id
         WHERE b.blocked_user_id = ?
           AND u.nexconn_user_id IS NOT NULL
           AND u.nexconn_user_id <> ''"
    );
    if (!$stmt) {
        return [];
    }

    appdb_stmt_bind_param($stmt, "i", $userId);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return [];
    }

    $result = appdb_stmt_get_result($stmt);
    if (!$result) {
        appdb_stmt_close($stmt);
        return [];
    }

    $ids = [];
    while ($row = appdb_fetch_assoc($result)) {
        $ids[] = (string) $row["nexconn_user_id"];
    }

    appdb_free_result($result);
    appdb_stmt_close($stmt);
    return $ids;
}
