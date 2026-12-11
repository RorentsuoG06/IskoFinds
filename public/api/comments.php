<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/MarketplaceSchema.php";
require_once __DIR__ . "/../../src/Services/ChatSafetyService.php";
require_once __DIR__ . "/../../src/Services/StorageService.php";
require_once __DIR__ . "/../../src/Services/NotificationService.php";

header("Content-Type: application/json; charset=UTF-8");

function commentsJsonResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function handleOptionalCommentImageUpload(): array
{
    if (!isset($_FILES["image"]) || !is_array($_FILES["image"]) || ($_FILES["image"]["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ["ok" => true, "url" => null, "error" => "", "status" => 200];
    }

    $file = $_FILES["image"];
    if (
        ($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
        !is_uploaded_file((string) ($file["tmp_name"] ?? "")) ||
        (int) ($file["size"] ?? 0) < 1 ||
        (int) ($file["size"] ?? 0) > 2 * 1024 * 1024
    ) {
        return ["ok" => false, "url" => null, "error" => "Comment image must be smaller than 2MB.", "status" => 422];
    }

    $allowed = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp",
    ];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string) $file["tmp_name"]);
    if (!isset($allowed[$mime])) {
        return ["ok" => false, "url" => null, "error" => "Use JPG, PNG, or WEBP images only.", "status" => 422];
    }

    $saved = storageUploadImage(
        (string) $file["tmp_name"],
        $mime,
        $allowed[$mime],
        "comments",
        "comment_" . bin2hex(random_bytes(12)),
        1000
    );
    if ($saved === null) {
        $err = storageLastError();
        return [
            "ok" => false,
            "url" => null,
            "error" => $err !== "" ? "Unable to save image. " . $err : "Unable to save image.",
            "status" => 500,
        ];
    }

    return ["ok" => true, "url" => $saved["url"], "error" => "", "status" => 200];
}

ensureSessionStarted();
restoreRememberedSession();
ensureMarketplaceFeatureSchema($conn);

$viewerId = isset($_SESSION["user_id"]) ? (int) $_SESSION["user_id"] : 0;

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $listingId = filter_var($_GET["listing_id"] ?? null, FILTER_VALIDATE_INT);
    if ($listingId === false || $listingId < 1) {
        appdb_close($conn);
        commentsJsonResponse(422, ["success" => false, "message" => "Invalid listing."]);
    }

    $listingStmt = appdb_prepare(
        $conn,
        "SELECT seller_user_id, approval_status FROM marketplace_listings WHERE listing_id = ? LIMIT 1"
    );
    if (!$listingStmt) {
        appdb_close($conn);
        commentsJsonResponse(500, ["success" => false, "message" => "Unable to load comments."]);
    }
    $sellerUserId = 0;
    $approvalStatus = "approved";
    appdb_stmt_bind_param($listingStmt, "i", $listingId);
    appdb_stmt_execute($listingStmt);
    appdb_stmt_bind_result($listingStmt, $sellerUserId, $approvalStatus);
    $found = appdb_stmt_fetch($listingStmt);
    appdb_stmt_close($listingStmt);

    if (
        !$found ||
        ((string) $approvalStatus !== "approved" && (int) $sellerUserId !== $viewerId && !isAdmin()) ||
        ($viewerId > 0 && (int) $sellerUserId !== $viewerId && isChatBlockedBetween($conn, $viewerId, (int) $sellerUserId))
    ) {
        appdb_close($conn);
        commentsJsonResponse(404, ["success" => false, "message" => "Listing not found."]);
    }

    $commentBlockSql = $viewerId > 0 ? " AND " . sqlNotBlockedBetween("c.user_id") : "";
    $stmt = appdb_prepare(
        $conn,
        "SELECT c.comment_id, c.listing_id, c.parent_comment_id, c.user_id, c.comment_text, c.image_path, c.created_at,
                u.full_name, u.username, u.avatar_path
         FROM marketplace_comments c
         INNER JOIN users u ON u.user_id = c.user_id
         WHERE c.listing_id = ?{$commentBlockSql}
         ORDER BY c.created_at ASC, c.comment_id ASC
         LIMIT 100"
    );
    if (!$stmt) {
        appdb_close($conn);
        commentsJsonResponse(500, ["success" => false, "message" => "Unable to load comments."]);
    }
    if ($viewerId > 0) {
        appdb_stmt_bind_param($stmt, "iii", $listingId, $viewerId, $viewerId);
    } else {
        appdb_stmt_bind_param($stmt, "i", $listingId);
    }
    appdb_stmt_execute($stmt);
    $result = appdb_stmt_get_result($stmt);

    $commentRows = [];
    if ($result) {
        while ($row = appdb_fetch_assoc($result)) {
            $commentUserId = (int) $row["user_id"];
            $commentRows[] = [
                "commentId" => (int) $row["comment_id"],
                "listingId" => (int) $row["listing_id"],
                "parentCommentId" => $row["parent_comment_id"] === null
                    ? null
                    : (int) $row["parent_comment_id"],
                "authorName" => (string) $row["full_name"],
                "authorUsername" => (string) $row["username"],
                "authorAvatar" => (string) ($row["avatar_path"] ?? ""),
                "isSeller" => $commentUserId === (int) $sellerUserId,
                "commentText" => (string) $row["comment_text"],
                "imagePath" => $row["image_path"] ? (string) $row["image_path"] : null,
                "createdAt" => formatUtcTimestamp((string) $row["created_at"], "M j, Y g:i A"),
                "canDelete" => $viewerId > 0 && ($commentUserId === $viewerId || (int) $sellerUserId === $viewerId),
                "canReply" => $viewerId > 0 && $row["parent_comment_id"] === null,
            ];
        }
        appdb_free_result($result);
    }
    appdb_stmt_close($stmt);

    $comments = [];
    $rootIndexes = [];
    foreach ($commentRows as $comment) {
        if ($comment["parentCommentId"] === null) {
            $comment["replies"] = [];
            $rootIndexes[$comment["commentId"]] = count($comments);
            $comments[] = $comment;
        }
    }
    foreach ($commentRows as $comment) {
        $parentId = $comment["parentCommentId"];
        if ($parentId !== null && isset($rootIndexes[$parentId])) {
            $comments[$rootIndexes[$parentId]]["replies"][] = $comment;
        }
    }
    appdb_close($conn);

    commentsJsonResponse(200, [
        "success" => true,
        "comments" => $comments,
    ]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    appdb_close($conn);
    commentsJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

if (!isAuthenticated()) {
    appdb_close($conn);
    commentsJsonResponse(401, ["success" => false, "message" => "Sign in to post a comment."]);
}

if (!isValidCsrfToken($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    appdb_close($conn);
    commentsJsonResponse(419, ["success" => false, "message" => "Refresh the page and try again."]);
}

$action = (string) ($_POST["action"] ?? "create");
if (!in_array($action, ["create", "reply", "delete"], true)) {
    appdb_close($conn);
    commentsJsonResponse(422, ["success" => false, "message" => "Invalid comment action."]);
}

if ($action === "delete") {
    $commentId = filter_var($_POST["comment_id"] ?? null, FILTER_VALIDATE_INT);
    if ($commentId === false || $commentId < 1) {
        appdb_close($conn);
        commentsJsonResponse(422, ["success" => false, "message" => "Invalid comment."]);
    }

    $lookupStmt = appdb_prepare(
        $conn,
        "SELECT c.user_id, l.seller_user_id, c.image_path
         FROM marketplace_comments c
         INNER JOIN marketplace_listings l ON l.listing_id = c.listing_id
         WHERE c.comment_id = ?
         LIMIT 1"
    );
    if (!$lookupStmt) {
        appdb_close($conn);
        commentsJsonResponse(500, ["success" => false, "message" => "Unable to delete comment."]);
    }
    $commentOwnerId = 0;
    $sellerUserId = 0;
    $commentImagePath = null;
    appdb_stmt_bind_param($lookupStmt, "i", $commentId);
    appdb_stmt_execute($lookupStmt);
    appdb_stmt_bind_result($lookupStmt, $commentOwnerId, $sellerUserId, $commentImagePath);
    $found = appdb_stmt_fetch($lookupStmt);
    appdb_stmt_close($lookupStmt);

    if (!$found) {
        appdb_close($conn);
        commentsJsonResponse(404, ["success" => false, "message" => "Comment not found."]);
    }
    if ((int) $commentOwnerId !== $viewerId && (int) $sellerUserId !== $viewerId) {
        appdb_close($conn);
        commentsJsonResponse(403, ["success" => false, "message" => "You cannot delete this comment."]);
    }

    $delStmt = appdb_prepare($conn, "DELETE FROM marketplace_comments WHERE comment_id = ?");
    appdb_stmt_bind_param($delStmt, "i", $commentId);
    appdb_stmt_execute($delStmt);
    appdb_stmt_close($delStmt);
    appdb_close($conn);

    if (is_string($commentImagePath) && $commentImagePath !== "") {
        storageDeleteImage($commentImagePath);
    }

    commentsJsonResponse(200, ["success" => true, "commentId" => (int) $commentId]);
}

$listingId = filter_var($_POST["listing_id"] ?? null, FILTER_VALIDATE_INT);
$parentCommentId = null;
if ($action === "reply") {
    $parentCommentId = filter_var($_POST["parent_comment_id"] ?? null, FILTER_VALIDATE_INT);
}
$commentText = trim((string) ($_POST["comment_text"] ?? ""));
if (
    $listingId === false ||
    $listingId < 1 ||
    ($action === "reply" && ($parentCommentId === false || $parentCommentId < 1)) ||
    $commentText === "" ||
    strlen($commentText) > 1000 ||
    preg_match('//u', $commentText) !== 1
) {
    appdb_close($conn);
    commentsJsonResponse(422, ["success" => false, "message" => "Please enter a comment (max 1,000 characters)."]);
}

$listingStmt = appdb_prepare(
    $conn,
    "SELECT seller_user_id, approval_status, name FROM marketplace_listings WHERE listing_id = ? LIMIT 1"
);
$sellerUserId = 0;
$approvalStatus = "approved";
$listingName = "";
appdb_stmt_bind_param($listingStmt, "i", $listingId);
appdb_stmt_execute($listingStmt);
appdb_stmt_bind_result($listingStmt, $sellerUserId, $approvalStatus, $listingName);
$found = appdb_stmt_fetch($listingStmt);
appdb_stmt_close($listingStmt);

if (!$found) {
    appdb_close($conn);
    commentsJsonResponse(404, ["success" => false, "message" => "Listing not found."]);
}
if ((string) $approvalStatus !== "approved") {
    appdb_close($conn);
    commentsJsonResponse(422, ["success" => false, "message" => "Comments are available once this listing is approved."]);
}
if ($viewerId !== (int) $sellerUserId && isChatBlockedBetween($conn, $viewerId, (int) $sellerUserId)) {
    appdb_close($conn);
    commentsJsonResponse(403, ["success" => false, "message" => "You cannot comment on this listing because one of you has blocked the other."]);
}

$parentCommentIdParam = null;
$parentCommentAuthorId = 0;
if ($action === "reply") {
    $parentStmt = appdb_prepare(
        $conn,
        "SELECT parent_comment_id, user_id
         FROM marketplace_comments
         WHERE comment_id = ? AND listing_id = ?
         LIMIT 1"
    );
    if (!$parentStmt) {
        appdb_close($conn);
        commentsJsonResponse(500, ["success" => false, "message" => "Unable to verify the comment."]);
    }
    $existingParentId = null;
    appdb_stmt_bind_param($parentStmt, "ii", $parentCommentId, $listingId);
    appdb_stmt_execute($parentStmt);
    appdb_stmt_bind_result($parentStmt, $existingParentId, $parentCommentAuthorId);
    $parentFound = appdb_stmt_fetch($parentStmt);
    appdb_stmt_close($parentStmt);

    if (!$parentFound) {
        appdb_close($conn);
        commentsJsonResponse(404, ["success" => false, "message" => "Comment not found."]);
    }
    if ($existingParentId !== null) {
        appdb_close($conn);
        commentsJsonResponse(422, ["success" => false, "message" => "Replies can only be posted to a listing comment."]);
    }
    if (
        (int) $parentCommentAuthorId > 0 &&
        (int) $parentCommentAuthorId !== $viewerId &&
        isChatBlockedBetween($conn, $viewerId, (int) $parentCommentAuthorId)
    ) {
        appdb_close($conn);
        commentsJsonResponse(403, ["success" => false, "message" => "You cannot reply to this comment because one of you has blocked the other."]);
    }
    $parentCommentIdParam = (int) $parentCommentId;
}

$uploadResult = handleOptionalCommentImageUpload();
if (!$uploadResult["ok"]) {
    appdb_close($conn);
    commentsJsonResponse($uploadResult["status"], ["success" => false, "message" => $uploadResult["error"]]);
}
$imagePathParam = $uploadResult["url"];

$insertStmt = appdb_prepare(
    $conn,
    "INSERT INTO marketplace_comments (listing_id, parent_comment_id, user_id, comment_text, image_path)
     VALUES (?, ?, ?, ?, ?)"
);
if (!$insertStmt) {
    if ($imagePathParam !== null) {
        storageDeleteImage($imagePathParam);
    }
    appdb_close($conn);
    commentsJsonResponse(500, ["success" => false, "message" => "Unable to post comment."]);
}
appdb_stmt_bind_param($insertStmt, "iiiss", $listingId, $parentCommentIdParam, $viewerId, $commentText, $imagePathParam);
if (!appdb_stmt_execute($insertStmt)) {
    appdb_stmt_close($insertStmt);
    if ($imagePathParam !== null) {
        storageDeleteImage($imagePathParam);
    }
    appdb_close($conn);
    commentsJsonResponse(500, ["success" => false, "message" => "Unable to post comment."]);
}
$commentId = (int) appdb_insert_id($conn);
appdb_stmt_close($insertStmt);

$userStmt = appdb_prepare(
    $conn,
    "SELECT full_name, username, avatar_path FROM users WHERE user_id = ? LIMIT 1"
);
$fullName = null;
$username = null;
$avatarPath = null;
appdb_stmt_bind_param($userStmt, "i", $viewerId);
appdb_stmt_execute($userStmt);
appdb_stmt_bind_result($userStmt, $fullName, $username, $avatarPath);
appdb_stmt_fetch($userStmt);
appdb_stmt_close($userStmt);

$commenterName = (string) ($fullName ?? "An Iskolar");
$commenterLabel = !empty($username) ? "{$commenterName} (@{$username})" : $commenterName;
$snippet = mb_strlen($commentText, "UTF-8") > 110
    ? mb_substr($commentText, 0, 107, "UTF-8") . "..."
    : $commentText;
$safeListingTitle = trim((string) $listingName) !== "" ? (string) $listingName : "your listing";
$listingLink = "listings.php?search=" . rawurlencode($safeListingTitle);

$sellerBlockedParentAuthor = $action === "reply"
    && (int) $parentCommentAuthorId > 0
    && (int) $parentCommentAuthorId !== (int) $sellerUserId
    && isChatBlockedBetween($conn, (int) $sellerUserId, (int) $parentCommentAuthorId);

if ((int) $sellerUserId > 0 && (int) $sellerUserId !== $viewerId && !$sellerBlockedParentAuthor) {
    $verb = $action === "reply" ? "replied on" : "commented on";
    $notifTitle = $action === "reply" ? "New Reply on Your Listing" : "New Comment on Your Listing";
    createUserNotification(
        $conn,
        (int) $sellerUserId,
        "listing_comment",
        $notifTitle,
        "{$commenterLabel} {$verb} \"{$safeListingTitle}\": \"{$snippet}\"",
        $listingLink
    );
}

if (
    $action === "reply" &&
    (int) $parentCommentAuthorId > 0 &&
    (int) $parentCommentAuthorId !== $viewerId &&
    (int) $parentCommentAuthorId !== (int) $sellerUserId
) {
    createUserNotification(
        $conn,
        (int) $parentCommentAuthorId,
        "listing_comment_reply",
        "New Reply to Your Comment",
        "{$commenterLabel} replied to your comment on \"{$safeListingTitle}\": \"{$snippet}\"",
        $listingLink
    );
}

appdb_close($conn);

$newComment = [
    "commentId" => $commentId,
    "listingId" => (int) $listingId,
    "parentCommentId" => $parentCommentIdParam,
    "authorName" => (string) ($fullName ?? "IskoFinds Student"),
    "authorUsername" => (string) ($username ?? ""),
    "authorAvatar" => (string) ($avatarPath ?? ""),
    "isSeller" => $viewerId === (int) $sellerUserId,
    "commentText" => $commentText,
    "imagePath" => $imagePathParam,
    "createdAt" => formatNowInAppTimezone("M j, Y g:i A"),
    "canDelete" => true,
    "canReply" => $parentCommentIdParam === null,
    "replies" => [],
];

commentsJsonResponse(201, $action === "reply"
    ? ["success" => true, "reply" => $newComment]
    : ["success" => true, "comment" => $newComment]);
