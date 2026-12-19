<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/MarketplaceSchema.php";
require_once __DIR__ . "/../../src/Services/ChatSafetyService.php";

header("Content-Type: application/json; charset=UTF-8");

function ratingsJsonResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function findQualifyingTransactionId(AppDatabaseConnection $conn, int $sellerUserId, int $viewerId): ?int
{
    if ($viewerId < 1 || $sellerUserId < 1 || $viewerId === $sellerUserId) {
        return null;
    }

    $stmt = appdb_prepare(
        $conn,
        "SELECT transaction_id
         FROM marketplace_transactions
         WHERE seller_user_id = ?
           AND buyer_user_id = ?
           AND status IN ('accepted', 'completed')
         ORDER BY created_at DESC, transaction_id DESC
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }

    appdb_stmt_bind_param($stmt, "ii", $sellerUserId, $viewerId);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return null;
    }

    $txId = 0;
    appdb_stmt_bind_result($stmt, $txId);
    $found = appdb_stmt_fetch($stmt);
    appdb_stmt_close($stmt);
    return $found ? (int) $txId : null;
}

function viewerHasAgreementWithSeller(AppDatabaseConnection $conn, int $sellerUserId, int $viewerId): bool
{
    return findQualifyingTransactionId($conn, $sellerUserId, $viewerId) !== null;
}

function buildSellerRatingPayload(AppDatabaseConnection $conn, int $sellerUserId, int $viewerId): array
{
    if ($viewerId > 0 && $viewerId !== $sellerUserId && isChatBlockedBetween($conn, $sellerUserId, $viewerId)) {
        return [
            "averageRating" => null,
            "totalRatings" => 0,
            "canRate" => false,
            "viewerRating" => null,
            "reviews" => [],
        ];
    }

    $summarySql = $conn->driver() === "pgsql"
        ? "SELECT avg_rating, rating_count
           FROM vw_seller_rating_summary
           WHERE seller_user_id = ?"
        : "SELECT AVG(rating) AS avg_rating, COUNT(*) AS rating_count
           FROM marketplace_seller_ratings
           WHERE seller_user_id = ?";
    $summaryStmt = appdb_prepare($conn, $summarySql);
    $avgRating = null;
    $ratingCount = 0;
    appdb_stmt_bind_param($summaryStmt, "i", $sellerUserId);
    appdb_stmt_execute($summaryStmt);
    appdb_stmt_bind_result($summaryStmt, $avgRating, $ratingCount);
    appdb_stmt_fetch($summaryStmt);
    appdb_stmt_close($summaryStmt);

    $viewerRating = null;
    if ($viewerId > 0) {
        $viewerStmt = appdb_prepare(
            $conn,
            "SELECT rating, review_text
             FROM marketplace_seller_ratings
             WHERE seller_user_id = ? AND rater_user_id = ?
             LIMIT 1"
        );
        $vRating = 0;
        $vReview = null;
        appdb_stmt_bind_param($viewerStmt, "ii", $sellerUserId, $viewerId);
        appdb_stmt_execute($viewerStmt);
        appdb_stmt_bind_result($viewerStmt, $vRating, $vReview);
        if (appdb_stmt_fetch($viewerStmt)) {
            $viewerRating = [
                "rating" => (int) $vRating,
                "reviewText" => (string) ($vReview ?? ""),
            ];
        }
        appdb_stmt_close($viewerStmt);
    }

    $reviewBlockSql = $viewerId > 0 ? " AND " . sqlNotBlockedBetween("r.rater_user_id") : "";
    $reviewsStmt = appdb_prepare(
        $conn,
        "SELECT r.rating, r.review_text, r.updated_at, u.full_name, u.username
         FROM marketplace_seller_ratings r
         INNER JOIN users u ON u.user_id = r.rater_user_id
         WHERE r.seller_user_id = ?{$reviewBlockSql}
         ORDER BY r.updated_at DESC, r.rating_id DESC
         LIMIT 20"
    );
    if ($viewerId > 0) {
        appdb_stmt_bind_param($reviewsStmt, "iii", $sellerUserId, $viewerId, $viewerId);
    } else {
        appdb_stmt_bind_param($reviewsStmt, "i", $sellerUserId);
    }
    appdb_stmt_execute($reviewsStmt);
    $result = appdb_stmt_get_result($reviewsStmt);

    $reviews = [];
    if ($result) {
        while ($row = appdb_fetch_assoc($result)) {
            $reviews[] = [
                "rating" => (int) $row["rating"],
                "reviewText" => (string) ($row["review_text"] ?? ""),
                "raterName" => (string) $row["full_name"],
                "raterUsername" => (string) $row["username"],
                "createdAt" => formatUtcTimestamp((string) $row["updated_at"], "M j, Y"),
            ];
        }
        appdb_free_result($result);
    }
    appdb_stmt_close($reviewsStmt);

    return [
        "averageRating" => (int) $ratingCount > 0 ? round((float) $avgRating, 1) : null,
        "totalRatings" => (int) $ratingCount,
        "canRate" => viewerHasAgreementWithSeller($conn, $sellerUserId, $viewerId),
        "viewerRating" => $viewerRating,
        "reviews" => $reviews,
    ];
}

ensureSessionStarted();
restoreRememberedSession();
ensureMarketplaceFeatureSchema($conn);

$viewerId = isset($_SESSION["user_id"]) ? (int) $_SESSION["user_id"] : 0;

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $sellerUserId = filter_var($_GET["seller_user_id"] ?? null, FILTER_VALIDATE_INT);
    if ($sellerUserId === false || $sellerUserId < 1) {
        appdb_close($conn);
        ratingsJsonResponse(422, ["success" => false, "message" => "Invalid seller."]);
    }

    $payload = buildSellerRatingPayload($conn, (int) $sellerUserId, $viewerId);
    appdb_close($conn);
    ratingsJsonResponse(200, array_merge(["success" => true], $payload));
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    appdb_close($conn);
    ratingsJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

if (!isAuthenticated()) {
    appdb_close($conn);
    ratingsJsonResponse(401, ["success" => false, "message" => "Sign in to rate this seller."]);
}

if (!isValidCsrfToken($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    appdb_close($conn);
    ratingsJsonResponse(419, ["success" => false, "message" => "Refresh the page and try again."]);
}

$sellerUserId = filter_var($_POST["seller_user_id"] ?? null, FILTER_VALIDATE_INT);
$listingIdRaw = $_POST["listing_id"] ?? null;
$listingId = filter_var($listingIdRaw, FILTER_VALIDATE_INT);
$rating = filter_var($_POST["rating"] ?? null, FILTER_VALIDATE_INT);
$reviewText = trim((string) ($_POST["review_text"] ?? ""));

if (
    $sellerUserId === false ||
    $sellerUserId < 1 ||
    $listingId === false ||
    $listingId < 1 ||
    $rating === false ||
    $rating < 1 ||
    $rating > 5 ||
    strlen($reviewText) > 500 ||
    preg_match('//u', $reviewText) !== 1
) {
    appdb_close($conn);
    ratingsJsonResponse(422, ["success" => false, "message" => "Select a rating between 1 and 5 stars."]);
}

if ((int) $sellerUserId === $viewerId) {
    appdb_close($conn);
    ratingsJsonResponse(422, ["success" => false, "message" => "You cannot rate yourself."]);
}
if (isChatBlockedBetween($conn, $viewerId, (int) $sellerUserId)) {
    appdb_close($conn);
    ratingsJsonResponse(403, ["success" => false, "message" => "You cannot rate this seller because one of you has blocked the other."]);
}

$userCheck = appdb_prepare($conn, "SELECT 1 FROM users WHERE user_id = ? LIMIT 1");
appdb_stmt_bind_param($userCheck, "i", $sellerUserId);
appdb_stmt_execute($userCheck);
appdb_stmt_store_result($userCheck);
$sellerExists = appdb_stmt_num_rows($userCheck) === 1;
appdb_stmt_close($userCheck);

if (!$sellerExists) {
    appdb_close($conn);
    ratingsJsonResponse(404, ["success" => false, "message" => "Seller not found."]);
}

$listingStmt = appdb_prepare(
    $conn,
    "SELECT seller_user_id FROM marketplace_listings WHERE listing_id = ? LIMIT 1"
);
if (!$listingStmt) {
    appdb_close($conn);
    ratingsJsonResponse(500, ["success" => false, "message" => "Unable to verify the listing."]);
}
$listingSellerId = 0;
appdb_stmt_bind_param($listingStmt, "i", $listingId);
appdb_stmt_execute($listingStmt);
appdb_stmt_bind_result($listingStmt, $listingSellerId);
$listingFound = appdb_stmt_fetch($listingStmt);
appdb_stmt_close($listingStmt);

if (!$listingFound) {
    appdb_close($conn);
    ratingsJsonResponse(404, ["success" => false, "message" => "Listing not found."]);
}
if ((int) $listingSellerId !== (int) $sellerUserId) {
    appdb_close($conn);
    ratingsJsonResponse(422, ["success" => false, "message" => "The listing does not belong to this seller."]);
}

$qualifyingTxId = findQualifyingTransactionId($conn, (int) $sellerUserId, $viewerId);
if ($qualifyingTxId === null) {
    appdb_close($conn);
    ratingsJsonResponse(403, [
        "success" => false,
        "message" => "You can only rate this seller after reaching an accepted agreement or completing a transaction with them."
    ]);
}

$reviewParam = $reviewText !== "" ? $reviewText : null;

if ($conn->driver() === "pgsql") {
    $upsertStmt = appdb_prepare(
        $conn,
        "CALL sp_submit_seller_rating(?, ?, ?, ?, ?)"
    );
} else {
    $upsertStmt = appdb_prepare(
        $conn,
        "INSERT INTO marketplace_seller_ratings
             (seller_user_id, rater_user_id, transaction_id, rating, review_text)
           VALUES (?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE
               transaction_id = VALUES(transaction_id),
               rating = VALUES(rating),
               review_text = VALUES(review_text)"
    );
}
if (!$upsertStmt) {
    appdb_close($conn);
    ratingsJsonResponse(500, ["success" => false, "message" => "Unable to save your rating."]);
}
appdb_stmt_bind_param($upsertStmt, "iiiis", $sellerUserId, $viewerId, $qualifyingTxId, $rating, $reviewParam);
if (!appdb_stmt_execute($upsertStmt)) {
    $dbError = appdb_stmt_error($upsertStmt);
    appdb_stmt_close($upsertStmt);
    appdb_close($conn);
    $message = str_contains(strtolower($dbError), "cannot rate yourself")
        ? "You cannot rate yourself."
        : "Unable to save your rating.";
    ratingsJsonResponse(500, ["success" => false, "message" => $message]);
}
appdb_stmt_close($upsertStmt);

$payload = buildSellerRatingPayload($conn, (int) $sellerUserId, $viewerId);
appdb_close($conn);
ratingsJsonResponse(200, array_merge([
    "success" => true,
    "message" => "Seller rating saved."
], $payload));
