<?php
mysqli_report(MYSQLI_REPORT_OFF);
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/MarketplaceSchema.php";

header("Content-Type: application/json; charset=UTF-8");

function commentsJsonResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

ensureSessionStarted();
restoreRememberedSession();
ensureMarketplaceFeatureSchema($conn);

$viewerId = isset($_SESSION["user_id"]) ? (int) $_SESSION["user_id"] : 0;

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $listingId = filter_var($_GET["listing_id"] ?? null, FILTER_VALIDATE_INT);
    if ($listingId === false || $listingId < 1) {
        mysqli_close($conn);
        commentsJsonResponse(422, ["success" => false, "message" => "Invalid listing."]);
    }

    $listingStmt = mysqli_prepare(
        $conn,
        "SELECT seller_user_id FROM marketplace_listings WHERE listing_id = ? LIMIT 1"
    );
    if (!$listingStmt) {
        mysqli_close($conn);
        commentsJsonResponse(500, ["success" => false, "message" => "Unable to load comments."]);
    }
    mysqli_stmt_bind_param($listingStmt, "i", $listingId);
    mysqli_stmt_execute($listingStmt);
    mysqli_stmt_bind_result($listingStmt, $sellerUserId);
    $found = mysqli_stmt_fetch($listingStmt);
    mysqli_stmt_close($listingStmt);

    if (!$found) {
        mysqli_close($conn);
        commentsJsonResponse(404, ["success" => false, "message" => "Listing not found."]);
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT c.comment_id, c.listing_id, c.parent_comment_id, c.user_id, c.comment_text, c.created_at,
                u.full_name, u.username, u.avatar_path
         FROM marketplace_comments c
         INNER JOIN users u ON u.user_id = c.user_id
         WHERE c.listing_id = ?
         ORDER BY c.created_at ASC, c.comment_id ASC
         LIMIT 100"
    );
    if (!$stmt) {
        mysqli_close($conn);
        commentsJsonResponse(500, ["success" => false, "message" => "Unable to load comments."]);
    }
    mysqli_stmt_bind_param($stmt, "i", $listingId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $commentRows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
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
                "createdAt" => date("M j, Y g:i A", strtotime((string) $row["created_at"])),
                "canDelete" => $viewerId > 0 && ($commentUserId === $viewerId || (int) $sellerUserId === $viewerId),
                "canReply" => $viewerId > 0 && $row["parent_comment_id"] === null,
            ];
        }
        mysqli_free_result($result);
    }
    mysqli_stmt_close($stmt);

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
    mysqli_close($conn);

    commentsJsonResponse(200, [
        "success" => true,
        "comments" => $comments,
    ]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    mysqli_close($conn);
    commentsJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

if (!isAuthenticated()) {
    mysqli_close($conn);
    commentsJsonResponse(401, ["success" => false, "message" => "Sign in to post a comment."]);
}

if (!isValidCsrfToken($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    mysqli_close($conn);
    commentsJsonResponse(419, ["success" => false, "message" => "Refresh the page and try again."]);
}

$action = (string) ($_POST["action"] ?? "create");
if (!in_array($action, ["create", "reply", "delete"], true)) {
    mysqli_close($conn);
    commentsJsonResponse(422, ["success" => false, "message" => "Invalid comment action."]);
}

if ($action === "delete") {
    $commentId = filter_var($_POST["comment_id"] ?? null, FILTER_VALIDATE_INT);
    if ($commentId === false || $commentId < 1) {
        mysqli_close($conn);
        commentsJsonResponse(422, ["success" => false, "message" => "Invalid comment."]);
    }

    $lookupStmt = mysqli_prepare(
        $conn,
        "SELECT c.user_id, l.seller_user_id
         FROM marketplace_comments c
         INNER JOIN marketplace_listings l ON l.listing_id = c.listing_id
         WHERE c.comment_id = ?
         LIMIT 1"
    );
    if (!$lookupStmt) {
        mysqli_close($conn);
        commentsJsonResponse(500, ["success" => false, "message" => "Unable to delete comment."]);
    }
    mysqli_stmt_bind_param($lookupStmt, "i", $commentId);
    mysqli_stmt_execute($lookupStmt);
    mysqli_stmt_bind_result($lookupStmt, $commentOwnerId, $sellerUserId);
    $found = mysqli_stmt_fetch($lookupStmt);
    mysqli_stmt_close($lookupStmt);

    if (!$found) {
        mysqli_close($conn);
        commentsJsonResponse(404, ["success" => false, "message" => "Comment not found."]);
    }
    if ((int) $commentOwnerId !== $viewerId && (int) $sellerUserId !== $viewerId) {
        mysqli_close($conn);
        commentsJsonResponse(403, ["success" => false, "message" => "You cannot delete this comment."]);
    }

    $delStmt = mysqli_prepare($conn, "DELETE FROM marketplace_comments WHERE comment_id = ?");
    mysqli_stmt_bind_param($delStmt, "i", $commentId);
    mysqli_stmt_execute($delStmt);
    mysqli_stmt_close($delStmt);
    mysqli_close($conn);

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
    mysqli_close($conn);
    commentsJsonResponse(422, ["success" => false, "message" => "Please enter a comment (max 1,000 characters)."]);
}

$listingStmt = mysqli_prepare(
    $conn,
    "SELECT seller_user_id FROM marketplace_listings WHERE listing_id = ? LIMIT 1"
);
mysqli_stmt_bind_param($listingStmt, "i", $listingId);
mysqli_stmt_execute($listingStmt);
mysqli_stmt_bind_result($listingStmt, $sellerUserId);
$found = mysqli_stmt_fetch($listingStmt);
mysqli_stmt_close($listingStmt);

if (!$found) {
    mysqli_close($conn);
    commentsJsonResponse(404, ["success" => false, "message" => "Listing not found."]);
}

$parentCommentIdParam = null;
if ($action === "reply") {
    $parentStmt = mysqli_prepare(
        $conn,
        "SELECT parent_comment_id
         FROM marketplace_comments
         WHERE comment_id = ? AND listing_id = ?
         LIMIT 1"
    );
    if (!$parentStmt) {
        mysqli_close($conn);
        commentsJsonResponse(500, ["success" => false, "message" => "Unable to verify the comment."]);
    }
    mysqli_stmt_bind_param($parentStmt, "ii", $parentCommentId, $listingId);
    mysqli_stmt_execute($parentStmt);
    mysqli_stmt_bind_result($parentStmt, $existingParentId);
    $parentFound = mysqli_stmt_fetch($parentStmt);
    mysqli_stmt_close($parentStmt);

    if (!$parentFound) {
        mysqli_close($conn);
        commentsJsonResponse(404, ["success" => false, "message" => "Comment not found."]);
    }
    if ($existingParentId !== null) {
        mysqli_close($conn);
        commentsJsonResponse(422, ["success" => false, "message" => "Replies can only be posted to a listing comment."]);
    }
    $parentCommentIdParam = (int) $parentCommentId;
}

$insertStmt = mysqli_prepare(
    $conn,
    "INSERT INTO marketplace_comments (listing_id, parent_comment_id, user_id, comment_text)
     VALUES (?, ?, ?, ?)"
);
if (!$insertStmt) {
    mysqli_close($conn);
    commentsJsonResponse(500, ["success" => false, "message" => "Unable to post comment."]);
}
mysqli_stmt_bind_param($insertStmt, "iiis", $listingId, $parentCommentIdParam, $viewerId, $commentText);
if (!mysqli_stmt_execute($insertStmt)) {
    mysqli_stmt_close($insertStmt);
    mysqli_close($conn);
    commentsJsonResponse(500, ["success" => false, "message" => "Unable to post comment."]);
}
$commentId = (int) mysqli_insert_id($conn);
mysqli_stmt_close($insertStmt);

$userStmt = mysqli_prepare(
    $conn,
    "SELECT full_name, username, avatar_path FROM users WHERE user_id = ? LIMIT 1"
);
mysqli_stmt_bind_param($userStmt, "i", $viewerId);
mysqli_stmt_execute($userStmt);
mysqli_stmt_bind_result($userStmt, $fullName, $username, $avatarPath);
mysqli_stmt_fetch($userStmt);
mysqli_stmt_close($userStmt);
mysqli_close($conn);

$newComment = [
    "commentId" => $commentId,
    "listingId" => (int) $listingId,
    "parentCommentId" => $parentCommentIdParam,
    "authorName" => (string) ($fullName ?? "PUPMarket Student"),
    "authorUsername" => (string) ($username ?? ""),
    "authorAvatar" => (string) ($avatarPath ?? ""),
    "isSeller" => $viewerId === (int) $sellerUserId,
    "commentText" => $commentText,
    "createdAt" => date("M j, Y g:i A"),
    "canDelete" => true,
    "canReply" => $parentCommentIdParam === null,
    "replies" => [],
];

commentsJsonResponse(201, $action === "reply"
    ? ["success" => true, "reply" => $newComment]
    : ["success" => true, "comment" => $newComment]);
