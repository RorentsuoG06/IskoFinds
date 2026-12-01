<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/MarketplaceSchema.php";

header("Content-Type: application/json; charset=UTF-8");

function transactionsJsonResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

ensureSessionStarted();
restoreRememberedSession();
ensureMarketplaceFeatureSchema($conn);

if (!isAuthenticated()) {
    appdb_close($conn);
    transactionsJsonResponse(401, ["success" => false, "message" => "Sign in to view your transactions."]);
}

$viewerId = (int) $_SESSION["user_id"];

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $page = filter_var($_GET["page"] ?? 1, FILTER_VALIDATE_INT);
    if ($page === false || $page < 1) {
        appdb_close($conn);
        transactionsJsonResponse(422, ["success" => false, "message" => "Choose a valid transaction history page."]);
    }
    $perPage = 30;

    $countStmt = appdb_prepare(
        $conn,
        "SELECT COUNT(*)
         FROM marketplace_transactions
         WHERE buyer_user_id = ? OR seller_user_id = ?"
    );
    if (!$countStmt) {
        error_log("Unable to prepare marketplace transaction history count.");
        appdb_close($conn);
        transactionsJsonResponse(500, [
            "success" => false,
            "message" => "Unable to load transaction history. Apply the marketplace transaction database migration and try again."
        ]);
    }
    appdb_stmt_bind_param($countStmt, "ii", $viewerId, $viewerId);
    if (!appdb_stmt_execute($countStmt)) {
        error_log("Unable to count marketplace transaction history: " . appdb_stmt_error($countStmt));
        appdb_stmt_close($countStmt);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to load transaction history."]);
    }
    $total = 0;
    appdb_stmt_bind_result($countStmt, $total);
    appdb_stmt_fetch($countStmt);
    appdb_stmt_close($countStmt);
    $total = (int) $total;
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = appdb_prepare(
        $conn,
        "SELECT transaction_id, listing_name_snapshot, listing_image_snapshot, transaction_type,
                price_snapshot, buyer_user_id, buyer_name_snapshot, buyer_username_snapshot,
                seller_user_id, seller_name_snapshot, seller_username_snapshot, status,
                buyer_confirmed_at, seller_confirmed_at, created_at, accepted_at, completed_at
         FROM marketplace_transactions
         WHERE buyer_user_id = ? OR seller_user_id = ?
         ORDER BY created_at DESC, transaction_id DESC
         LIMIT ? OFFSET ?"
    );
    if (!$stmt) {
        error_log("Unable to prepare marketplace transaction history.");
        appdb_close($conn);
        transactionsJsonResponse(500, [
            "success" => false,
            "message" => "Unable to load transaction history. Apply the marketplace transaction database migration and try again."
        ]);
    }

    appdb_stmt_bind_param($stmt, "iiii", $viewerId, $viewerId, $perPage, $offset);
    if (!appdb_stmt_execute($stmt)) {
        error_log("Unable to load marketplace transaction history: " . appdb_stmt_error($stmt));
        appdb_stmt_close($stmt);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to load transaction history."]);
    }

    $result = appdb_stmt_get_result($stmt);
    if (!$result) {
        error_log("Unable to read marketplace transaction history: " . appdb_stmt_error($stmt));
        appdb_stmt_close($stmt);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to load transaction history."]);
    }

    $transactions = [];
    while ($row = appdb_fetch_assoc($result)) {
        $transactions[] = [
            "transactionId" => (int) $row["transaction_id"],
            "listingName" => (string) $row["listing_name_snapshot"],
            "listingImage" => (string) $row["listing_image_snapshot"],
            "transactionType" => (string) $row["transaction_type"],
            "price" => (float) $row["price_snapshot"],
            "buyerName" => (string) $row["buyer_name_snapshot"],
            "buyerUsername" => (string) $row["buyer_username_snapshot"],
            "sellerName" => (string) $row["seller_name_snapshot"],
            "sellerUsername" => (string) $row["seller_username_snapshot"],
            "status" => (string) $row["status"],
            "buyerConfirmedAt" => $row["buyer_confirmed_at"],
            "sellerConfirmedAt" => $row["seller_confirmed_at"],
            "createdAt" => (string) $row["created_at"],
            "acceptedAt" => $row["accepted_at"],
            "completedAt" => $row["completed_at"],
            "viewerRole" => (int) $row["buyer_user_id"] === $viewerId ? "buyer" : "seller",
        ];
    }
    appdb_free_result($result);
    appdb_stmt_close($stmt);
    appdb_close($conn);

    transactionsJsonResponse(200, [
        "success" => true,
        "transactions" => $transactions,
        "pagination" => [
            "page" => $page,
            "perPage" => $perPage,
            "total" => $total,
            "totalPages" => $totalPages,
        ],
    ]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    appdb_close($conn);
    transactionsJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

if (!isValidCsrfToken($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    appdb_close($conn);
    transactionsJsonResponse(419, ["success" => false, "message" => "Refresh the page and try again."]);
}

$action = trim((string) ($_POST["action"] ?? ""));
if (!in_array($action, ["create", "accept", "decline", "cancel", "confirm_completion"], true)) {
    appdb_close($conn);
    transactionsJsonResponse(422, ["success" => false, "message" => "Choose a valid transaction action."]);
}

if ($action === "create") {
    $listingId = filter_var($_POST["listing_id"] ?? null, FILTER_VALIDATE_INT);
    if ($listingId === false || $listingId < 1) {
        appdb_close($conn);
        transactionsJsonResponse(422, ["success" => false, "message" => "Choose a valid listing."]);
    }
    if (!appdb_begin_transaction($conn)) {
        error_log("Unable to begin marketplace transaction request.");
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to send the transaction request."]);
    }

    $listingStmt = appdb_prepare(
        $conn,
        "SELECT l.listing_id, l.name,
                COALESCE(
                    (SELECT i.image_path
                     FROM marketplace_listing_images i
                     WHERE i.listing_id = l.listing_id
                     ORDER BY i.sort_order ASC, i.image_id ASC
                     LIMIT 1),
                    'images/no-image.jpg'
                ) AS image_path,
                tt.name AS transaction_type, l.price,
                l.seller_user_id, seller.full_name, seller.username
         FROM marketplace_listings l
         INNER JOIN users seller ON seller.user_id = l.seller_user_id
         INNER JOIN transaction_types tt ON tt.transaction_type_id = l.transaction_type_id
         WHERE l.listing_id = ?
         LIMIT 1
         FOR UPDATE OF l"
    );
    if (!$listingStmt) {
        error_log("Unable to prepare marketplace transaction listing lookup.");
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to verify this listing."]);
    }
    appdb_stmt_bind_param($listingStmt, "i", $listingId);
    if (!appdb_stmt_execute($listingStmt)) {
        error_log("Unable to load marketplace transaction listing: " . appdb_stmt_error($listingStmt));
        appdb_stmt_close($listingStmt);
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to verify this listing."]);
    }
    $listingResult = appdb_stmt_get_result($listingStmt);
    $listing = $listingResult ? appdb_fetch_assoc($listingResult) : null;
    if ($listingResult) {
        appdb_free_result($listingResult);
    }
    appdb_stmt_close($listingStmt);

    if (!$listing) {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(404, ["success" => false, "message" => "Listing not found."]);
    }
    if ((int) $listing["seller_user_id"] === $viewerId) {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(422, ["success" => false, "message" => "You cannot request a transaction for your own listing."]);
    }

    $activeStmt = appdb_prepare(
        $conn,
        "SELECT transaction_id
         FROM marketplace_transactions
         WHERE listing_id = ?
           AND (
               status IN ('pending', 'accepted')
               OR (status = 'completed' AND transaction_type IN ('Selling', 'Trading'))
           )
         LIMIT 1"
    );
    if (!$activeStmt) {
        error_log("Unable to prepare active marketplace transaction check.");
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, [
            "success" => false,
            "message" => "Unable to send the request. Apply the marketplace transaction database migration and try again."
        ]);
    }
    appdb_stmt_bind_param($activeStmt, "i", $listingId);
    if (!appdb_stmt_execute($activeStmt)) {
        error_log("Unable to check active marketplace transactions: " . appdb_stmt_error($activeStmt));
        appdb_stmt_close($activeStmt);
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to check listing availability."]);
    }
    appdb_stmt_store_result($activeStmt);
    $isUnavailable = appdb_stmt_num_rows($activeStmt) > 0;
    appdb_stmt_close($activeStmt);
    if ($isUnavailable) {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(409, [
            "success" => false,
            "message" => "This listing already has an active request or has been completed."
        ]);
    }

    $buyerStmt = appdb_prepare($conn, "SELECT full_name, username FROM users WHERE user_id = ? LIMIT 1");
    if (!$buyerStmt) {
        error_log("Unable to prepare marketplace transaction buyer lookup.");
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to verify your account."]);
    }
    appdb_stmt_bind_param($buyerStmt, "i", $viewerId);
    if (!appdb_stmt_execute($buyerStmt)) {
        error_log("Unable to load marketplace transaction buyer: " . appdb_stmt_error($buyerStmt));
        appdb_stmt_close($buyerStmt);
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to verify your account."]);
    }
    $buyerResult = appdb_stmt_get_result($buyerStmt);
    $buyer = $buyerResult ? appdb_fetch_assoc($buyerResult) : null;
    if ($buyerResult) {
        appdb_free_result($buyerResult);
    }
    appdb_stmt_close($buyerStmt);
    if (!$buyer) {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(401, ["success" => false, "message" => "Sign in again to send a request."]);
    }

    $sellerUserId = (int) $listing["seller_user_id"];
    $listingName = (string) $listing["name"];
    $listingImage = (string) $listing["image_path"];
    $transactionType = (string) $listing["transaction_type"];
    $price = (float) $listing["price"];
    $buyerName = (string) $buyer["full_name"];
    $buyerUsername = (string) $buyer["username"];
    $sellerName = (string) $listing["full_name"];
    $sellerUsername = (string) $listing["username"];

    $insertStmt = appdb_prepare(
        $conn,
        "INSERT INTO marketplace_transactions
            (listing_id, listing_name_snapshot, listing_image_snapshot, transaction_type,
             price_snapshot, buyer_user_id, buyer_name_snapshot, buyer_username_snapshot,
             seller_user_id, seller_name_snapshot, seller_username_snapshot)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    if (!$insertStmt) {
        error_log("Unable to prepare marketplace transaction request.");
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to send the transaction request."]);
    }
    appdb_stmt_bind_param(
        $insertStmt,
        "isssdississ",
        $listingId,
        $listingName,
        $listingImage,
        $transactionType,
        $price,
        $viewerId,
        $buyerName,
        $buyerUsername,
        $sellerUserId,
        $sellerName,
        $sellerUsername
    );
    if (!appdb_stmt_execute($insertStmt)) {
        error_log("Unable to create marketplace transaction request: " . appdb_stmt_error($insertStmt));
        appdb_stmt_close($insertStmt);
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to send the transaction request."]);
    }
    $transactionId = appdb_insert_id($conn);
    appdb_stmt_close($insertStmt);
    if (!appdb_commit($conn)) {
        error_log("Unable to commit marketplace transaction request.");
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to send the transaction request."]);
    }
    appdb_close($conn);
    transactionsJsonResponse(201, [
        "success" => true,
        "transactionId" => $transactionId,
        "message" => "Transaction request sent. The seller must accept before either person can confirm completion."
    ]);
}

$transactionId = filter_var($_POST["transaction_id"] ?? null, FILTER_VALIDATE_INT);
if ($transactionId === false || $transactionId < 1) {
    appdb_close($conn);
    transactionsJsonResponse(422, ["success" => false, "message" => "Choose a valid transaction."]);
}
if (!appdb_begin_transaction($conn)) {
    error_log("Unable to begin marketplace transaction update.");
    appdb_close($conn);
    transactionsJsonResponse(500, ["success" => false, "message" => "Unable to update this transaction."]);
}

$transactionStmt = appdb_prepare(
    $conn,
    "SELECT transaction_id, buyer_user_id, seller_user_id, status,
            buyer_confirmed_at, seller_confirmed_at
     FROM marketplace_transactions
     WHERE transaction_id = ?
     LIMIT 1
     FOR UPDATE"
);
if (!$transactionStmt) {
    error_log("Unable to prepare marketplace transaction lookup.");
    appdb_rollback($conn);
    appdb_close($conn);
    transactionsJsonResponse(500, ["success" => false, "message" => "Unable to update this transaction."]);
}
appdb_stmt_bind_param($transactionStmt, "i", $transactionId);
if (!appdb_stmt_execute($transactionStmt)) {
    error_log("Unable to load marketplace transaction: " . appdb_stmt_error($transactionStmt));
    appdb_stmt_close($transactionStmt);
    appdb_rollback($conn);
    appdb_close($conn);
    transactionsJsonResponse(500, ["success" => false, "message" => "Unable to update this transaction."]);
}
$transactionResult = appdb_stmt_get_result($transactionStmt);
$transaction = $transactionResult ? appdb_fetch_assoc($transactionResult) : null;
if ($transactionResult) {
    appdb_free_result($transactionResult);
}
appdb_stmt_close($transactionStmt);

if (!$transaction) {
    appdb_rollback($conn);
    appdb_close($conn);
    transactionsJsonResponse(404, ["success" => false, "message" => "Transaction not found."]);
}

$buyerUserId = $transaction["buyer_user_id"] === null ? 0 : (int) $transaction["buyer_user_id"];
$sellerUserId = $transaction["seller_user_id"] === null ? 0 : (int) $transaction["seller_user_id"];
$status = (string) $transaction["status"];
$nextStatus = null;
$role = null;

if ($action === "accept" || $action === "decline") {
    if ($sellerUserId !== $viewerId) {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(403, ["success" => false, "message" => "Only the seller can respond to this request."]);
    }
    if ($status !== "pending") {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(409, ["success" => false, "message" => "This request is no longer waiting for a seller response."]);
    }
    $nextStatus = $action === "accept" ? "accepted" : "declined";
} elseif ($action === "cancel") {
    if ($buyerUserId !== $viewerId) {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(403, ["success" => false, "message" => "Only the buyer can cancel this request."]);
    }
    if ($status !== "pending") {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(409, ["success" => false, "message" => "Only pending requests can be cancelled."]);
    }
    $nextStatus = "cancelled";
} elseif ($action === "confirm_completion") {
    if ($buyerUserId === $viewerId) {
        $role = "buyer";
    } elseif ($sellerUserId === $viewerId) {
        $role = "seller";
    } else {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(403, ["success" => false, "message" => "You are not a participant in this transaction."]);
    }
    if ($status !== "accepted") {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(409, ["success" => false, "message" => "Only accepted transactions can be confirmed."]);
    }

    $ownConfirmedAt = $role === "buyer"
        ? $transaction["buyer_confirmed_at"]
        : $transaction["seller_confirmed_at"];
    $otherConfirmedAt = $role === "buyer"
        ? $transaction["seller_confirmed_at"]
        : $transaction["buyer_confirmed_at"];

    if ($ownConfirmedAt === null) {
        if ($role === "buyer") {
            $confirmSql = $otherConfirmedAt === null
                ? "UPDATE marketplace_transactions
                   SET buyer_confirmed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                   WHERE transaction_id = ? AND status = 'accepted'"
                : "UPDATE marketplace_transactions
                   SET buyer_confirmed_at = CURRENT_TIMESTAMP, status = 'completed',
                       completed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                   WHERE transaction_id = ? AND status = 'accepted'";
        } else {
            $confirmSql = $otherConfirmedAt === null
                ? "UPDATE marketplace_transactions
                   SET seller_confirmed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                   WHERE transaction_id = ? AND status = 'accepted'"
                : "UPDATE marketplace_transactions
                   SET seller_confirmed_at = CURRENT_TIMESTAMP, status = 'completed',
                       completed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                   WHERE transaction_id = ? AND status = 'accepted'";
        }
        $confirmStmt = appdb_prepare($conn, $confirmSql);
        if (!$confirmStmt) {
            error_log("Unable to prepare marketplace transaction completion confirmation.");
            appdb_rollback($conn);
            appdb_close($conn);
            transactionsJsonResponse(500, ["success" => false, "message" => "Unable to confirm completion."]);
        }
        appdb_stmt_bind_param($confirmStmt, "i", $transactionId);
        if (!appdb_stmt_execute($confirmStmt) || appdb_stmt_affected_rows($confirmStmt) !== 1) {
            error_log("Unable to confirm marketplace transaction completion: " . appdb_stmt_error($confirmStmt));
            appdb_stmt_close($confirmStmt);
            appdb_rollback($conn);
            appdb_close($conn);
            transactionsJsonResponse(500, ["success" => false, "message" => "Unable to confirm completion."]);
        }
        appdb_stmt_close($confirmStmt);
    }

    $nextStatus = $otherConfirmedAt === null ? "accepted" : "completed";
}

if ($nextStatus !== null && $action !== "confirm_completion") {
    $acceptedAtSql = $nextStatus === "accepted" ? ", accepted_at = CURRENT_TIMESTAMP" : "";
    $updateStmt = appdb_prepare(
        $conn,
        "UPDATE marketplace_transactions
         SET status = ?, updated_at = CURRENT_TIMESTAMP{$acceptedAtSql}
         WHERE transaction_id = ? AND status = 'pending'"
    );
    if (!$updateStmt) {
        error_log("Unable to prepare marketplace transaction status update.");
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to update this transaction."]);
    }
    appdb_stmt_bind_param($updateStmt, "si", $nextStatus, $transactionId);
    if (!appdb_stmt_execute($updateStmt) || appdb_stmt_affected_rows($updateStmt) !== 1) {
        error_log("Unable to update marketplace transaction status: " . appdb_stmt_error($updateStmt));
        appdb_stmt_close($updateStmt);
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(409, ["success" => false, "message" => "This transaction has already changed. Refresh and try again."]);
    }
    appdb_stmt_close($updateStmt);
}

if (!appdb_commit($conn)) {
    error_log("Unable to commit marketplace transaction update.");
    appdb_rollback($conn);
    appdb_close($conn);
    transactionsJsonResponse(500, ["success" => false, "message" => "Unable to update this transaction."]);
}

appdb_close($conn);
$message = match ($action) {
    "accept" => "Request accepted. Both people can now confirm completion.",
    "decline" => "Request declined.",
    "cancel" => "Request cancelled.",
    "confirm_completion" => $nextStatus === "completed"
        ? "Both people confirmed completion. Your digital receipt is ready."
        : "Your confirmation was saved. The transaction will complete when the other person confirms.",
    default => "Transaction updated.",
};
transactionsJsonResponse(200, [
    "success" => true,
    "status" => $nextStatus,
    "message" => $message,
]);
