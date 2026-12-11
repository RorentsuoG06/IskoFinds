<?php
declare(strict_types=1);

/**
 * Creates an in-app user notification safely (non-fatal if DB insert fails).
 * Accepts either a PDO instance or an AppDatabaseConnection wrapper.
 */
function createUserNotification(
    PDO|AppDatabaseConnection $db,
    int $userId,
    string $type,
    string $title,
    string $message,
    ?string $linkUrl = null
): bool {
    if ($userId < 1) {
        return false;
    }

    $cleanType = mb_substr(trim($type), 0, 50, "UTF-8");
    $cleanTitle = mb_substr(trim($title), 0, 160, "UTF-8");
    $cleanMessage = mb_substr(trim($message), 0, 1500, "UTF-8");
    $cleanLink = $linkUrl !== null && trim($linkUrl) !== ""
        ? mb_substr(trim($linkUrl), 0, 255, "UTF-8")
        : null;

    if ($cleanType === "" || $cleanTitle === "" || $cleanMessage === "") {
        return false;
    }

    try {
        if ($db instanceof PDO) {
            $stmt = $db->prepare(
                "INSERT INTO user_notifications (user_id, type, title, message, link_url)
                 VALUES (:user_id, :type, :title, :message, :link_url)"
            );
            $stmt->bindValue(":user_id", $userId, PDO::PARAM_INT);
            $stmt->bindValue(":type", $cleanType, PDO::PARAM_STR);
            $stmt->bindValue(":title", $cleanTitle, PDO::PARAM_STR);
            $stmt->bindValue(":message", $cleanMessage, PDO::PARAM_STR);
            $stmt->bindValue(":link_url", $cleanLink, $cleanLink !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            return $stmt->execute();
        }

        $stmt = appdb_prepare(
            $db,
            "INSERT INTO user_notifications (user_id, type, title, message, link_url)
             VALUES (?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            error_log("Unable to prepare user notification insert: " . $db->error());
            return false;
        }
        appdb_stmt_bind_param($stmt, "issss", $userId, $cleanType, $cleanTitle, $cleanMessage, $cleanLink);
        $ok = appdb_stmt_execute($stmt);
        if (!$ok) {
            error_log("Unable to save user notification: " . appdb_stmt_error($stmt));
        }
        appdb_stmt_close($stmt);
        return $ok;
    } catch (Throwable $e) {
        error_log("User notification creation error: " . $e->getMessage());
        return false;
    }
}
