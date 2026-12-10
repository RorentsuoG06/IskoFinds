<?php
declare(strict_types=1);

require_once __DIR__ . "/ResendService.php";
require_once __DIR__ . "/NexconnService.php";
require_once __DIR__ . "/StorageService.php";
require_once __DIR__ . "/NotificationService.php";

function moderationDbBool(mixed $value): bool
{
    return $value === true || $value === 1 || $value === "1" || $value === "t" || $value === "true";
}

function moderationAllowedActions(): array
{
    return [
        "none",
        "warn",
        "remove_listing",
        "warn_remove_listing",
        "suspend_user",
        "unsuspend_user",
        "delete_user",
    ];
}

function moderationFetchUser(AppDatabaseConnection $conn, int $userId): ?array
{
    if ($userId < 1) {
        return null;
    }

    $stmt = appdb_prepare(
        $conn,
        "SELECT user_id, full_name, email, username, avatar_path, is_admin,
                is_suspended, suspended_reason, warning_count, nexconn_user_id
         FROM users
         WHERE user_id = ?
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    appdb_stmt_bind_param($stmt, "i", $userId);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return null;
    }
    $result = appdb_stmt_get_result($stmt);
    $row = $result ? appdb_fetch_assoc($result) : null;
    if ($result) {
        appdb_free_result($result);
    }
    appdb_stmt_close($stmt);
    if (!$row) {
        return null;
    }

    return [
        "user_id" => (int) $row["user_id"],
        "full_name" => (string) ($row["full_name"] ?? ""),
        "email" => (string) ($row["email"] ?? ""),
        "username" => (string) ($row["username"] ?? ""),
        "avatar_path" => $row["avatar_path"] ? (string) $row["avatar_path"] : null,
        "is_admin" => moderationDbBool($row["is_admin"] ?? false),
        "is_suspended" => moderationDbBool($row["is_suspended"] ?? false),
        "suspended_reason" => $row["suspended_reason"] ? (string) $row["suspended_reason"] : null,
        "warning_count" => (int) ($row["warning_count"] ?? 0),
        "nexconn_user_id" => $row["nexconn_user_id"] ? (string) $row["nexconn_user_id"] : null,
    ];
}

function moderationDeleteListingWithImages(AppDatabaseConnection $conn, int $listingId): bool
{
    if ($listingId < 1) {
        return false;
    }

    $images = [];
    $imgStmt = appdb_prepare(
        $conn,
        "SELECT image_path FROM marketplace_listing_images WHERE listing_id = ?"
    );
    if ($imgStmt) {
        appdb_stmt_bind_param($imgStmt, "i", $listingId);
        if (appdb_stmt_execute($imgStmt)) {
            $res = appdb_stmt_get_result($imgStmt);
            if ($res) {
                while ($row = appdb_fetch_assoc($res)) {
                    if (!empty($row["image_path"])) {
                        $images[] = (string) $row["image_path"];
                    }
                }
                appdb_free_result($res);
            }
        }
        appdb_stmt_close($imgStmt);
    }

    $delStmt = appdb_prepare($conn, "DELETE FROM marketplace_listings WHERE listing_id = ?");
    if (!$delStmt) {
        return false;
    }
    appdb_stmt_bind_param($delStmt, "i", $listingId);
    $ok = appdb_stmt_execute($delStmt) && appdb_stmt_affected_rows($delStmt) > 0;
    appdb_stmt_close($delStmt);

    if ($ok) {
        foreach (array_unique($images) as $path) {
            storageDeleteImage($path);
        }
    }

    return $ok;
}

function moderationRevokeRememberTokens(AppDatabaseConnection $conn, int $userId): void
{
    $stmt = appdb_prepare($conn, "DELETE FROM remember_tokens WHERE user_id = ?");
    if ($stmt) {
        appdb_stmt_bind_param($stmt, "i", $userId);
        appdb_stmt_execute($stmt);
        appdb_stmt_close($stmt);
    }
}

function moderationDeleteUserAccount(AppDatabaseConnection $conn, array $targetUser): bool
{
    $userId = (int) $targetUser["user_id"];
    if ($userId < 1) {
        return false;
    }

    $imagesToDelete = [];
    if (!empty($targetUser["avatar_path"])) {
        $imagesToDelete[] = (string) $targetUser["avatar_path"];
    }

    $imgStmt = appdb_prepare(
        $conn,
        "SELECT i.image_path
         FROM marketplace_listing_images i
         INNER JOIN marketplace_listings l ON l.listing_id = i.listing_id
         WHERE l.seller_user_id = ?"
    );
    if ($imgStmt) {
        appdb_stmt_bind_param($imgStmt, "i", $userId);
        if (appdb_stmt_execute($imgStmt)) {
            $res = appdb_stmt_get_result($imgStmt);
            if ($res) {
                while ($row = appdb_fetch_assoc($res)) {
                    if (!empty($row["image_path"])) {
                        $imagesToDelete[] = (string) $row["image_path"];
                    }
                }
                appdb_free_result($res);
            }
        }
        appdb_stmt_close($imgStmt);
    }

    moderationRevokeRememberTokens($conn, $userId);

    $delStmt = appdb_prepare($conn, "DELETE FROM users WHERE user_id = ?");
    if (!$delStmt) {
        return false;
    }
    appdb_stmt_bind_param($delStmt, "i", $userId);
    $deleted = appdb_stmt_execute($delStmt) && appdb_stmt_affected_rows($delStmt) > 0;
    appdb_stmt_close($delStmt);

    if ($deleted) {
        foreach (array_unique($imagesToDelete) as $path) {
            storageDeleteImage($path);
        }
    }

    return $deleted;
}

/**
 * Executes a manual moderation enforcement action (warning, listing removal,
 * account suspension/reinstatement, or account deletion) and prepares official
 * email + Nexconn direct chat notices.
 *
 * @param array{
 *   action: string,
 *   moderator_id: int,
 *   target_user_id: ?int,
 *   listing_id: ?int,
 *   context_summary: string,
 *   default_reason: string,
 *   moderator_note: string,
 *   link_url?: string
 * } $options
 */
function moderationApplyEnforcement(AppDatabaseConnection $conn, array $options): array
{
    $action = (string) ($options["action"] ?? "none");
    $moderatorId = (int) ($options["moderator_id"] ?? 0);
    $targetUserId = isset($options["target_user_id"]) && $options["target_user_id"] !== null
        ? (int) $options["target_user_id"]
        : 0;
    $listingId = isset($options["listing_id"]) && $options["listing_id"] !== null
        ? (int) $options["listing_id"]
        : 0;
    $contextSummary = trim((string) ($options["context_summary"] ?? "Moderation Review"));
    $defaultReason = trim((string) ($options["default_reason"] ?? "Violation of IskoFinds community guidelines."));
    $moderatorNote = trim((string) ($options["moderator_note"] ?? ""));
    $defaultLinkUrl = trim((string) ($options["link_url"] ?? ""));

    if ($action === "none") {
        return [
            "ok" => true,
            "httpStatus" => 200,
            "error" => "",
            "actionApplied" => "none",
            "summary" => "Moderation decision saved.",
            "emailSent" => false,
            "emailError" => "",
            "chatWarning" => null,
            "notificationSent" => false,
        ];
    }

    if (!in_array($action, moderationAllowedActions(), true)) {
        return [
            "ok" => false,
            "httpStatus" => 422,
            "error" => "Invalid enforcement action.",
        ];
    }

    $targetUser = $targetUserId > 0 ? moderationFetchUser($conn, $targetUserId) : null;
    if ($targetUser === null) {
        return [
            "ok" => false,
            "httpStatus" => 404,
            "error" => "The reported user account no longer exists.",
        ];
    }

    if (in_array($action, ["suspend_user", "unsuspend_user", "delete_user"], true)) {
        if ($targetUser["user_id"] === $moderatorId) {
            return [
                "ok" => false,
                "httpStatus" => 422,
                "error" => "You cannot suspend or delete your own administrator account.",
            ];
        }
        if ($targetUser["is_admin"]) {
            return [
                "ok" => false,
                "httpStatus" => 422,
                "error" => "Administrator accounts cannot be suspended or deleted from the moderation queue.",
            ];
        }
    }

    $reasonMessage = $moderatorNote !== "" ? $moderatorNote : $defaultReason;
    $listingRemoved = false;
    $warningCount = $targetUser["warning_count"];
    $isSuspended = $targetUser["is_suspended"];

    if (in_array($action, ["remove_listing", "warn_remove_listing"], true)) {
        if ($listingId < 1) {
            return [
                "ok" => false,
                "httpStatus" => 422,
                "error" => "This report has no active listing left to remove.",
            ];
        }
        $listingRemoved = moderationDeleteListingWithImages($conn, $listingId);
        if (!$listingRemoved) {
            return [
                "ok" => false,
                "httpStatus" => 404,
                "error" => "The reported listing was already removed.",
            ];
        }
    }

    if (in_array($action, ["warn", "warn_remove_listing", "suspend_user"], true)) {
        $warnStmt = appdb_prepare(
            $conn,
            "UPDATE users SET warning_count = warning_count + 1 WHERE user_id = ?"
        );
        if ($warnStmt) {
            appdb_stmt_bind_param($warnStmt, "i", $targetUserId);
            if (appdb_stmt_execute($warnStmt)) {
                $warningCount++;
            }
            appdb_stmt_close($warnStmt);
        }
    }

    if ($action === "suspend_user") {
        $reasonShort = mb_substr($reasonMessage, 0, 500, "UTF-8");
        $suspSql = $conn->driver() === "pgsql"
            ? "UPDATE users SET is_suspended = TRUE, suspended_reason = ?, suspended_at = CURRENT_TIMESTAMP WHERE user_id = ?"
            : "UPDATE users SET is_suspended = 1, suspended_reason = ?, suspended_at = CURRENT_TIMESTAMP WHERE user_id = ?";
        $suspStmt = appdb_prepare($conn, $suspSql);
        if (!$suspStmt) {
            return ["ok" => false, "httpStatus" => 500, "error" => "Unable to suspend user account."];
        }
        appdb_stmt_bind_param($suspStmt, "si", $reasonShort, $targetUserId);
        if (!appdb_stmt_execute($suspStmt)) {
            appdb_stmt_close($suspStmt);
            return ["ok" => false, "httpStatus" => 500, "error" => "Unable to suspend user account."];
        }
        appdb_stmt_close($suspStmt);
        moderationRevokeRememberTokens($conn, $targetUserId);
        $isSuspended = true;
    }

    if ($action === "unsuspend_user") {
        $unsuspSql = $conn->driver() === "pgsql"
            ? "UPDATE users SET is_suspended = FALSE, suspended_reason = NULL, suspended_at = NULL WHERE user_id = ?"
            : "UPDATE users SET is_suspended = 0, suspended_reason = NULL, suspended_at = NULL WHERE user_id = ?";
        $unsuspStmt = appdb_prepare($conn, $unsuspSql);
        if (!$unsuspStmt) {
            return ["ok" => false, "httpStatus" => 500, "error" => "Unable to lift user suspension."];
        }
        appdb_stmt_bind_param($unsuspStmt, "i", $targetUserId);
        if (!appdb_stmt_execute($unsuspStmt)) {
            appdb_stmt_close($unsuspStmt);
            return ["ok" => false, "httpStatus" => 500, "error" => "Unable to lift user suspension."];
        }
        appdb_stmt_close($unsuspStmt);
        $isSuspended = false;
    }

    $noticeMeta = [
        "warn" => [
            "title" => "Official IskoFinds Moderation Warning",
            "subject" => "[IskoFinds Moderation] Official Account Warning",
            "actionLabel" => "Official warning issued",
            "summary" => "Official warning issued to @{$targetUser['username']}.",
        ],
        "remove_listing" => [
            "title" => "IskoFinds Listing Removed",
            "subject" => "[IskoFinds Moderation] Your Listing Was Removed",
            "actionLabel" => "Reported listing removed from the marketplace",
            "summary" => "Reported listing removed and notice sent to @{$targetUser['username']}.",
        ],
        "warn_remove_listing" => [
            "title" => "Official Warning & Listing Removed",
            "subject" => "[IskoFinds Moderation] Warning Issued & Listing Removed",
            "actionLabel" => "Official warning issued and reported listing removed",
            "summary" => "Official warning issued and reported listing removed for @{$targetUser['username']}.",
        ],
        "suspend_user" => [
            "title" => "IskoFinds Account Suspended",
            "subject" => "[IskoFinds Moderation] Your Account Has Been Suspended",
            "actionLabel" => "Account suspended (sign-in and marketplace access restricted)",
            "summary" => "Account @{$targetUser['username']} has been suspended.",
        ],
        "unsuspend_user" => [
            "title" => "IskoFinds Account Suspension Lifted",
            "subject" => "[IskoFinds Moderation] Your Account Access Has Been Restored",
            "actionLabel" => "Account suspension lifted",
            "summary" => "Suspension lifted for @{$targetUser['username']}.",
        ],
        "delete_user" => [
            "title" => "IskoFinds Account Permanently Removed",
            "subject" => "[IskoFinds Moderation] Your Account Has Been Permanently Removed",
            "actionLabel" => "Account permanently removed due to policy violation",
            "summary" => "Account @{$targetUser['username']} has been permanently deleted.",
        ],
    ][$action];

    $emailResult = ["success" => false, "error" => "User has no email address on file."];
    if ($targetUser["email"] !== "") {
        $emailResult = sendModerationNoticeEmailWithResend(
            $targetUser["email"],
            $targetUser["full_name"] !== "" ? $targetUser["full_name"] : $targetUser["username"],
            $noticeMeta["title"],
            $noticeMeta["subject"],
            $contextSummary,
            $reasonMessage,
            $noticeMeta["actionLabel"],
            in_array($action, ["warn", "warn_remove_listing", "suspend_user"], true) ? $warningCount : null
        );
    }

    $chatWarning = null;
    if ($action !== "delete_user" && $targetUser["user_id"] !== $moderatorId) {
        $targetNexconnId = nexconnUserId($conn, $targetUser["user_id"]);
        if ($targetNexconnId !== null) {
            nexconnEnsureUserRegistered(
                $targetNexconnId,
                $targetUser["full_name"] !== "" ? $targetUser["full_name"] : $targetUser["username"]
            );

            $warningCountText = in_array($action, ["warn", "warn_remove_listing", "suspend_user"], true)
                ? " (Total warnings: {$warningCount})"
                : "";
            $chatText = "[IskoFinds Moderation — {$noticeMeta['title']}]\n"
                . "Case: {$contextSummary}\n"
                . "Action: {$noticeMeta['actionLabel']}{$warningCountText}\n"
                . "Note: {$reasonMessage}\n"
                . "Please follow IskoFinds community guidelines. Repeated or severe violations may result in account suspension or removal.";

            $chatWarning = [
                "nexconnUserId" => $targetNexconnId,
                "recipientUsername" => $targetUser["username"],
                "message" => $chatText,
            ];
        }
    }

    $notificationSent = false;
    if ($action !== "delete_user") {
        $notifConfig = [
            "warn" => [
                "type" => "moderation_warning",
                "title" => "Official Moderation Warning",
                "message" => "{$contextSummary}. {$reasonMessage} (Total warnings: {$warningCount})",
                "link" => $defaultLinkUrl !== "" ? $defaultLinkUrl : "profile.php",
            ],
            "remove_listing" => [
                "type" => "moderation_listing_removed",
                "title" => "Listing Removed by Admin",
                "message" => "{$contextSummary}. {$reasonMessage}",
                "link" => "my_listings.php",
            ],
            "warn_remove_listing" => [
                "type" => "moderation_warning",
                "title" => "Warning Issued & Listing Removed",
                "message" => "{$contextSummary}. {$reasonMessage} (Total warnings: {$warningCount})",
                "link" => "my_listings.php",
            ],
            "suspend_user" => [
                "type" => "moderation_suspended",
                "title" => "Account Suspended by Admin",
                "message" => "{$contextSummary}. {$reasonMessage} (Total warnings: {$warningCount})",
                "link" => "profile.php",
            ],
            "unsuspend_user" => [
                "type" => "moderation_restored",
                "title" => "Account Suspension Lifted",
                "message" => "Your account access has been restored. {$reasonMessage}",
                "link" => "profile.php",
            ],
        ][$action] ?? null;

        if ($notifConfig !== null) {
            $notificationSent = createUserNotification(
                $conn,
                $targetUser["user_id"],
                $notifConfig["type"],
                $notifConfig["title"],
                $notifConfig["message"],
                $notifConfig["link"]
            );
        }
    }

    if ($action === "delete_user") {
        if (!moderationDeleteUserAccount($conn, $targetUser)) {
            return [
                "ok" => false,
                "httpStatus" => 500,
                "error" => "Unable to delete the user account.",
            ];
        }
    }

    return [
        "ok" => true,
        "httpStatus" => 200,
        "error" => "",
        "actionApplied" => $action,
        "summary" => $noticeMeta["summary"],
        "listingRemoved" => $listingRemoved,
        "emailSent" => (bool) ($emailResult["success"] ?? false),
        "emailError" => (string) ($emailResult["error"] ?? ""),
        "chatWarning" => $chatWarning,
        "notificationSent" => $notificationSent,
        "warningCount" => $warningCount,
        "isSuspended" => $isSuspended,
    ];
}
