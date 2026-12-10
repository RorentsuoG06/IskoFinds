<?php
declare(strict_types=1);

/**
 * Provides chat user-blocking lookups and keyword/profanity auto-flagging.
 */

require_once __DIR__ . "/../../config/datetime.php";

function defaultChatProfanityRules(): array
{
    return [
        "high" => [
            "putangina",
            "putang ina",
            "putanginamo",
            "putang ina mo",
            "tangina",
            "tang ina",
            "tanginamo",
            "tangina mo",
            "kingina",
            "king ina",
            "pota",
            "puta",
            "punyeta",
            "pakingshet",
            "hayop ka",
            "mamatay ka na",
            "fuck",
            "fucker",
            "fucking",
            "motherfucker",
            "stfu",
            "cunt",
            "kill yourself",
            "kys",
            "go die",
            "rape",
            "nigger",
            "nigga",
            "faggot",
            "retard",
            "shabu",
            "marijuana",
            "weed",
            "cocaine",
            "ecstasy",
            "illegal drugs",
            "gun for sale",
            "firearm",
            "fake id",
            "fake diploma",
            "fake receipt",
            "stolen phone",
            "stolen item",
            "carding",
            "hacked account",
            "phishing",
        ],
        "medium" => [
            "gago",
            "gagu",
            "tanga",
            "bobo",
            "bubu",
            "ulol",
            "olol",
            "tarantado",
            "pakyu",
            "pak you",
            "kupal",
            "hinayupak",
            "ungas",
            "ogag",
            "inutil",
            "siraulo",
            "bwisit",
            "buwisit",
            "peste",
            "leche",
            "walanghiya",
            "walang hiya",
            "lintik",
            "hudas",
            "mangmang",
            "epal",
            "bugok",
            "engot",
            "shunga",
            "tonta",
            "tonto",
            "malandi",
            "pokpok",
            "kantot",
            "iyot",
            "tite",
            "puke",
            "jakol",
            "libog",
            "bastos",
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
            "stupid",
            "dumbass",
            "jackass",
            "dipshit",
            "loser",
            "wtf",
            "horny",
            "nudes",
            "send nudes",
            "sext",
            "exam leakage",
            "answer key for sale",
            "ghostwriting",
            "do my exam",
            "take my exam",
        ],
        "low" => [
            "scam",
            "scammer",
            "scamming",
            "budol",
            "manloloko",
            "bogus buyer",
            "bogus seller",
            "joy miner",
            "joy reserver",
            "fake proof",
            "edited receipt",
            "peke",
            "fake item",
            "replica",
            "send first",
            "gcash first",
            "maya first",
            "paymaya first",
            "pay first",
            "payment first",
            "downpayment first",
            "dp first",
            "deposit first",
            "bank transfer first",
            "wire transfer",
            "western union",
            "crypto",
            "bitcoin",
            "usdt",
            "double your money",
            "easy money",
            "loan shark",
            "pautang",
            "telegram",
            "whatsapp",
            "viber",
            "click this link",
            "free load",
            "free gcash",
            "otp code",
            "send otp",
            "share otp",
            "send password",
            "pin code",
            "cvv",
        ],
    ];
}

function chatProfanityRules(?AppDatabaseConnection $conn = null): array
{
    static $cachedDbRules = null;

    if ($conn !== null) {
        if ($cachedDbRules !== null) {
            return $cachedDbRules;
        }

        try {
            $result = appdb_query(
                $conn,
                "SELECT keyword, severity FROM moderation_keywords ORDER BY keyword ASC"
            );
            if ($result instanceof AppDatabaseResult) {
                $dbRules = [
                    "high" => [],
                    "medium" => [],
                    "low" => [],
                ];
                $count = 0;
                while ($row = appdb_fetch_assoc($result)) {
                    $kw = mb_strtolower(trim((string) ($row["keyword"] ?? "")), "UTF-8");
                    $sev = strtolower(trim((string) ($row["severity"] ?? "medium")));
                    if ($kw !== "" && isset($dbRules[$sev])) {
                        $dbRules[$sev][] = $kw;
                        $count++;
                    }
                }
                appdb_free_result($result);
                if ($count > 0) {
                    $cachedDbRules = $dbRules;
                    return $cachedDbRules;
                }
            }
        } catch (Throwable $e) {
            error_log("Unable to load moderation_keywords from database: " . $e->getMessage());
        }
    }

    return defaultChatProfanityRules();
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

function evaluateChatMessage(string $text, ?AppDatabaseConnection $conn = null): array
{
    $rawLower = mb_strtolower(trim($text), "UTF-8");
    $normalized = normalizeChatTextForMatching($text);
    if ($rawLower === "" && $normalized === "") {
        return ["flagged" => false, "matched" => [], "severity" => "low"];
    }

    $matched = [];
    $severityOrder = ["low" => 1, "medium" => 2, "high" => 3];
    $highestSeverity = "low";

    foreach (chatProfanityRules($conn) as $severity => $keywords) {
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

/**
 * Returns a parameterized SQL predicate asserting that no block exists in
 * either direction between the viewer (bind `$viewerId, $viewerId` for the two
 * `?` placeholders) and the given user-ID column (e.g. `l.seller_user_id`).
 */
function sqlNotBlockedBetween(string $userIdColumn): string
{
    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(\.[a-zA-Z_][a-zA-Z0-9_]*)?$/', $userIdColumn)) {
        throw new InvalidArgumentException("Invalid column expression for block filter.");
    }

    return "NOT EXISTS (
        SELECT 1
        FROM chat_user_blocks cb
        WHERE (cb.blocker_user_id = ? AND cb.blocked_user_id = {$userIdColumn})
           OR (cb.blocker_user_id = {$userIdColumn} AND cb.blocked_user_id = ?)
    )";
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
            "createdAt" => formatUtcTimestamp((string) $row["created_at"], "M j, Y · g:i A"),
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
