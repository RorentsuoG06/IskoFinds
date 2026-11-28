<?php
mysqli_report(MYSQLI_REPORT_OFF);
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/MarketplaceSchema.php";

header("Content-Type: application/json; charset=UTF-8");

function ratingsJsonResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function buildSellerRatingPayload(mysqli $conn, int $sellerUserId, int $viewerId): array
{
    $summaryStmt = mysqli_prepare(
        $conn,
        "SELECT AVG(rating) AS avg_rating, COUNT(*) AS rating_count
         FROM marketplace_seller_ratings
         WHERE seller_user_id = ?"
    );
    mysqli_stmt_bind_param($summaryStmt, "i", $sellerUserId);
    mysqli_stmt_execute($summaryStmt);
    mysqli_stmt_bind_result($summaryStmt, $avgRating, $ratingCount);
    mysqli_stmt_fetch($summaryStmt);
    mysqli_stmt_close($summaryStmt);

    $viewerRating = null;
    if ($viewerId > 0) {
        $viewerStmt = mysqli_prepare(
            $conn,
            "SELECT rating, review_text
             FROM marketplace_seller_ratings
             WHERE seller_user_id = ? AND rater_user_id = ?
             LIMIT 1"
        );
        mysqli_stmt_bind_param($viewerStmt, "ii", $sellerUserId, $viewerId);
        mysqli_stmt_execute($viewerStmt);
        mysqli_stmt_bind_result($viewerStmt, $vRating, $vReview);
        if (mysqli_stmt_fetch($viewerStmt)) {
            $viewerRating = [
                "rating" => (int) $vRating,
                "reviewText" => (string) ($vReview ?? ""),
            ];
        }
        mysqli_stmt_close($viewerStmt);
    }

    $reviewsStmt = mysqli_prepare(
        $conn,
        "SELECT r.rating, r.review_text, r.updated_at, u.full_name, u.username
         FROM marketplace_seller_ratings r
         INNER JOIN users u ON u.user_id = r.rater_user_id
         WHERE r.seller_user_id = ?
         ORDER BY r.updated_at DESC, r.rating_id DESC
         LIMIT 20"
    );
    mysqli_stmt_bind_param($reviewsStmt, "i", $sellerUserId);
    mysqli_stmt_execute($reviewsStmt);
    $result = mysqli_stmt_get_result($reviewsStmt);

    $reviews = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $reviews[] = [
                "rating" => (int) $row["rating"],
                "reviewText" => (string) ($row["review_text"] ?? ""),
                "raterName" => (string) $row["full_name"],
                "raterUsername" => (string) $row["username"],
                "createdAt" => date("M j, Y", strtotime((string) $row["updated_at"])),
            ];
        }
        mysqli_free_result($result);
    }
    mysqli_stmt_close($reviewsStmt);

    return [
        "averageRating" => (int) $ratingCount > 0 ? round((float) $avgRating, 1) : null,
        "totalRatings" => (int) $ratingCount,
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
        mysqli_close($conn);
        ratingsJsonResponse(422, ["success" => false, "message" => "Invalid seller."]);
    }

    $payload = buildSellerRatingPayload($conn, (int) $sellerUserId, $viewerId);
    mysqli_close($conn);
    ratingsJsonResponse(200, array_merge(["success" => true], $payload));
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    mysqli_close($conn);
    ratingsJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

if (!isAuthenticated()) {
    mysqli_close($conn);
    ratingsJsonResponse(401, ["success" => false, "message" => "Sign in to rate this seller."]);
}

if (!isValidCsrfToken($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    mysqli_close($conn);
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
    mysqli_close($conn);
    ratingsJsonResponse(422, ["success" => false, "message" => "Select a rating between 1 and 5 stars."]);
}

if ((int) $sellerUserId === $viewerId) {
    mysqli_close($conn);
    ratingsJsonResponse(422, ["success" => false, "message" => "You cannot rate yourself."]);
}

$userCheck = mysqli_prepare($conn, "SELECT 1 FROM users WHERE user_id = ? LIMIT 1");
mysqli_stmt_bind_param($userCheck, "i", $sellerUserId);
mysqli_stmt_execute($userCheck);
mysqli_stmt_store_result($userCheck);
$sellerExists = mysqli_stmt_num_rows($userCheck) === 1;
mysqli_stmt_close($userCheck);

if (!$sellerExists) {
    mysqli_close($conn);
    ratingsJsonResponse(404, ["success" => false, "message" => "Seller not found."]);
}

$listingStmt = mysqli_prepare(
    $conn,
    "SELECT seller_user_id FROM marketplace_listings WHERE listing_id = ? LIMIT 1"
);
if (!$listingStmt) {
    mysqli_close($conn);
    ratingsJsonResponse(500, ["success" => false, "message" => "Unable to verify the listing."]);
}
mysqli_stmt_bind_param($listingStmt, "i", $listingId);
mysqli_stmt_execute($listingStmt);
mysqli_stmt_bind_result($listingStmt, $listingSellerId);
$listingFound = mysqli_stmt_fetch($listingStmt);
mysqli_stmt_close($listingStmt);

if (!$listingFound) {
    mysqli_close($conn);
    ratingsJsonResponse(404, ["success" => false, "message" => "Listing not found."]);
}
if ((int) $listingSellerId !== (int) $sellerUserId) {
    mysqli_close($conn);
    ratingsJsonResponse(422, ["success" => false, "message" => "The listing does not belong to this seller."]);
}

$listingIdParam = (int) $listingId;
$reviewParam = $reviewText !== "" ? $reviewText : null;

$upsertStmt = mysqli_prepare(
    $conn,
    "INSERT INTO marketplace_seller_ratings (seller_user_id, rater_user_id, listing_id, rating, review_text)
     VALUES (?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE
         listing_id = VALUES(listing_id),
         rating = VALUES(rating),
         review_text = VALUES(review_text)"
);
if (!$upsertStmt) {
    mysqli_close($conn);
    ratingsJsonResponse(500, ["success" => false, "message" => "Unable to save your rating."]);
}
mysqli_stmt_bind_param($upsertStmt, "iiiis", $sellerUserId, $viewerId, $listingIdParam, $rating, $reviewParam);
if (!mysqli_stmt_execute($upsertStmt)) {
    mysqli_stmt_close($upsertStmt);
    mysqli_close($conn);
    ratingsJsonResponse(500, ["success" => false, "message" => "Unable to save your rating."]);
}
mysqli_stmt_close($upsertStmt);

$payload = buildSellerRatingPayload($conn, (int) $sellerUserId, $viewerId);
mysqli_close($conn);
ratingsJsonResponse(200, array_merge([
    "success" => true,
    "message" => "Seller rating saved."
], $payload));
