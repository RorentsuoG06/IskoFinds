<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/MarketplaceSchema.php";
require_once __DIR__ . "/../../src/Services/ChatSafetyService.php";
require_once __DIR__ . "/../../src/Services/NotificationService.php";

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
        "SELECT transaction_id, listing_id, listing_name_snapshot, listing_image_snapshot, transaction_type,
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

    $rawRows = [];
    $activeListingIds = [];
    while ($row = appdb_fetch_assoc($result)) {
        $rawRows[] = $row;
        if (
            $row["listing_id"] !== null &&
            in_array((string) $row["status"], ["pending", "accepted"], true)
        ) {
            $activeListingIds[] = (int) $row["listing_id"];
        }
    }
    appdb_free_result($result);
    appdb_stmt_close($stmt);

    $activeByListing = [];
    $activeListingIds = array_values(array_unique($activeListingIds));
    if ($activeListingIds !== []) {
        $placeholders = implode(",", array_fill(0, count($activeListingIds), "?"));
        $queueStmt = appdb_prepare(
            $conn,
            "SELECT transaction_id, listing_id, status
             FROM marketplace_transactions
             WHERE listing_id IN ({$placeholders})
               AND status IN ('pending', 'accepted')
             ORDER BY transaction_id ASC"
        );
        if ($queueStmt) {
            $bindTypes = str_repeat("i", count($activeListingIds));
            $bindArgs = [$bindTypes];
            foreach ($activeListingIds as &$lidRef) {
                $bindArgs[] = &$lidRef;
            }
            unset($lidRef);
            call_user_func_array([$queueStmt, "bind_param"], $bindArgs);
            if (appdb_stmt_execute($queueStmt)) {
                $qRes = appdb_stmt_get_result($queueStmt);
                if ($qRes) {
                    while ($qRow = appdb_fetch_assoc($qRes)) {
                        $lid = (int) $qRow["listing_id"];
                        $activeByListing[$lid][] = [
                            "transactionId" => (int) $qRow["transaction_id"],
                            "status" => (string) $qRow["status"],
                        ];
                    }
                    appdb_free_result($qRes);
                }
            }
            appdb_stmt_close($queueStmt);
        }
    }

    $transactions = [];
    foreach ($rawRows as $row) {
        $isBuyer = (int) $row["buyer_user_id"] === $viewerId;
        $counterpartyUserId = $isBuyer
            ? ($row["seller_user_id"] !== null ? (int) $row["seller_user_id"] : 0)
            : ($row["buyer_user_id"] !== null ? (int) $row["buyer_user_id"] : 0);
        $canChat = $counterpartyUserId > 0 && !isChatBlockedBetween($conn, $viewerId, $counterpartyUserId);

        $txId = (int) $row["transaction_id"];
        $txStatus = (string) $row["status"];
        $txListingId = $row["listing_id"] !== null ? (int) $row["listing_id"] : null;
        $otherAcceptedActive = false;
        $queuedBehindCount = 0;
        $backupWaitingCount = 0;

        if ($txListingId !== null && isset($activeByListing[$txListingId])) {
            foreach ($activeByListing[$txListingId] as $peerTx) {
                if ($peerTx["transactionId"] === $txId) {
                    continue;
                }
                if ($txStatus === "pending") {
                    if ($peerTx["status"] === "accepted") {
                        $otherAcceptedActive = true;
                        $queuedBehindCount++;
                    } elseif ($peerTx["transactionId"] < $txId) {
                        $queuedBehindCount++;
                    } else {
                        $backupWaitingCount++;
                    }
                } elseif ($txStatus === "accepted" && $peerTx["status"] === "pending") {
                    $backupWaitingCount++;
                }
            }
        }

        $transactions[] = [
            "transactionId" => $txId,
            "listingId" => $txListingId,
            "listingName" => (string) $row["listing_name_snapshot"],
            "listingImage" => (string) $row["listing_image_snapshot"],
            "transactionType" => (string) $row["transaction_type"],
            "price" => (float) $row["price_snapshot"],
            "buyerName" => (string) $row["buyer_name_snapshot"],
            "buyerUsername" => (string) $row["buyer_username_snapshot"],
            "sellerName" => (string) $row["seller_name_snapshot"],
            "sellerUsername" => (string) $row["seller_username_snapshot"],
            "status" => $txStatus,
            "buyerConfirmedAt" => $row["buyer_confirmed_at"],
            "sellerConfirmedAt" => $row["seller_confirmed_at"],
            "createdAt" => (string) $row["created_at"],
            "acceptedAt" => $row["accepted_at"],
            "completedAt" => $row["completed_at"],
            "viewerRole" => $isBuyer ? "buyer" : "seller",
            "counterpartyUserId" => $canChat ? $counterpartyUserId : null,
            "canChat" => $canChat,
            "otherAcceptedActive" => $otherAcceptedActive,
            "queuedBehindCount" => $queuedBehindCount,
            "backupWaitingCount" => $backupWaitingCount,
        ];
    }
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
                tt.name AS transaction_type, l.price, l.approval_status,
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
    if ((string) ($listing["approval_status"] ?? "approved") !== "approved") {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(422, ["success" => false, "message" => "This listing is not yet approved for transactions."]);
    }
    if ((int) $listing["seller_user_id"] === $viewerId) {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(422, ["success" => false, "message" => "You cannot request a transaction for your own listing."]);
    }
    if (isChatBlockedBetween($conn, $viewerId, (int) $listing["seller_user_id"])) {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(403, ["success" => false, "message" => "You cannot request a transaction with this user because one of you has blocked the other."]);
    }

    $completedStmt = appdb_prepare(
        $conn,
        "SELECT transaction_id
         FROM marketplace_transactions
         WHERE listing_id = ?
           AND status = 'completed'
           AND transaction_type IN ('Selling', 'Trading')
         LIMIT 1"
    );
    if (!$completedStmt) {
        error_log("Unable to prepare completed marketplace transaction check.");
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, [
            "success" => false,
            "message" => "Unable to send the request. Apply the marketplace transaction database migration and try again."
        ]);
    }
    appdb_stmt_bind_param($completedStmt, "i", $listingId);
    if (!appdb_stmt_execute($completedStmt)) {
        error_log("Unable to check completed marketplace transactions: " . appdb_stmt_error($completedStmt));
        appdb_stmt_close($completedStmt);
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to check listing availability."]);
    }
    appdb_stmt_store_result($completedStmt);
    $isAlreadyCompleted = appdb_stmt_num_rows($completedStmt) > 0;
    appdb_stmt_close($completedStmt);
    if ($isAlreadyCompleted) {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(409, [
            "success" => false,
            "message" => "This listing has already been completed."
        ]);
    }

    $ownActiveStmt = appdb_prepare(
        $conn,
        "SELECT transaction_id
         FROM marketplace_transactions
         WHERE listing_id = ?
           AND buyer_user_id = ?
           AND status IN ('pending', 'accepted')
         LIMIT 1"
    );
    if (!$ownActiveStmt) {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to verify existing requests."]);
    }
    appdb_stmt_bind_param($ownActiveStmt, "ii", $listingId, $viewerId);
    if (!appdb_stmt_execute($ownActiveStmt)) {
        appdb_stmt_close($ownActiveStmt);
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(500, ["success" => false, "message" => "Unable to verify existing requests."]);
    }
    appdb_stmt_store_result($ownActiveStmt);
    $alreadyHasRequest = appdb_stmt_num_rows($ownActiveStmt) > 0;
    appdb_stmt_close($ownActiveStmt);
    if ($alreadyHasRequest) {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(409, [
            "success" => false,
            "message" => "You already have an active transaction request for this listing."
        ]);
    }

    $otherActiveCount = 0;
    $otherActiveStmt = appdb_prepare(
        $conn,
        "SELECT COUNT(*)
         FROM marketplace_transactions
         WHERE listing_id = ?
           AND status IN ('pending', 'accepted')"
    );
    if ($otherActiveStmt) {
        appdb_stmt_bind_param($otherActiveStmt, "i", $listingId);
        if (appdb_stmt_execute($otherActiveStmt)) {
            appdb_stmt_bind_result($otherActiveStmt, $otherActiveCount);
            appdb_stmt_fetch($otherActiveStmt);
        }
        appdb_stmt_close($otherActiveStmt);
    }
    $otherActiveCount = (int) $otherActiveCount;
    $isQueuedRequest = $otherActiveCount > 0;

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
    createUserNotification(
        $conn,
        $sellerUserId,
        "transaction_request",
        $isQueuedRequest ? "New Backup Transaction Request" : "New Transaction Request",
        $isQueuedRequest
            ? "{$buyerName} (@{$buyerUsername}) submitted a backup {$transactionType} request for \"{$listingName}\" while another transaction is ongoing."
            : "{$buyerName} (@{$buyerUsername}) requested a {$transactionType} transaction for \"{$listingName}\".",
        "transactions.php"
    );
    appdb_close($conn);
    transactionsJsonResponse(201, [
        "success" => true,
        "transactionId" => $transactionId,
        "isQueued" => $isQueuedRequest,
        "queuedAheadCount" => $otherActiveCount,
        "message" => $isQueuedRequest
            ? "Backup request sent! This item already has an ongoing transaction — you will be notified if it is completed or falls through."
            : "Transaction request sent. The seller must accept before either person can confirm completion."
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
    "SELECT transaction_id, listing_id, listing_name_snapshot, transaction_type,
            buyer_user_id, seller_user_id, status,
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

$txListingId = $transaction["listing_id"] === null ? 0 : (int) $transaction["listing_id"];
$txType = (string) ($transaction["transaction_type"] ?? "Selling");
$buyerUserId = $transaction["buyer_user_id"] === null ? 0 : (int) $transaction["buyer_user_id"];
$sellerUserId = $transaction["seller_user_id"] === null ? 0 : (int) $transaction["seller_user_id"];
$status = (string) $transaction["status"];
$nextStatus = null;
$role = null;
$waitingBuyersToNotify = [];
$backupNotificationMode = "";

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
    if ($action === "accept" && $txListingId > 0) {
        $conflictStmt = appdb_prepare(
            $conn,
            "SELECT transaction_id, status
             FROM marketplace_transactions
             WHERE listing_id = ?
               AND transaction_id <> ?
               AND (
                   status = 'accepted'
                   OR (status = 'completed' AND transaction_type IN ('Selling', 'Trading'))
               )
             LIMIT 1
             FOR UPDATE"
        );
        if ($conflictStmt) {
            appdb_stmt_bind_param($conflictStmt, "ii", $txListingId, $transactionId);
            if (appdb_stmt_execute($conflictStmt)) {
                $conflictRes = appdb_stmt_get_result($conflictStmt);
                $conflictRow = $conflictRes ? appdb_fetch_assoc($conflictRes) : null;
                if ($conflictRes) {
                    appdb_free_result($conflictRes);
                }
                if ($conflictRow) {
                    appdb_stmt_close($conflictStmt);
                    appdb_rollback($conn);
                    appdb_close($conn);
                    $conflictMsg = (string) $conflictRow["status"] === "completed"
                        ? "This listing has already been completed."
                        : "Another transaction for this listing is currently accepted and in progress. Complete or cancel it before accepting another request.";
                    transactionsJsonResponse(409, ["success" => false, "message" => $conflictMsg]);
                }
            }
            appdb_stmt_close($conflictStmt);
        }
    }
    $nextStatus = $action === "accept" ? "accepted" : "declined";
} elseif ($action === "cancel") {
    if ($status === "pending") {
        if ($buyerUserId !== $viewerId) {
            appdb_rollback($conn);
            appdb_close($conn);
            transactionsJsonResponse(403, ["success" => false, "message" => "Only the buyer can cancel a pending request."]);
        }
    } elseif ($status === "accepted") {
        if ($buyerUserId !== $viewerId && $sellerUserId !== $viewerId) {
            appdb_rollback($conn);
            appdb_close($conn);
            transactionsJsonResponse(403, ["success" => false, "message" => "Only the buyer or seller can cancel an ongoing transaction."]);
        }
    } else {
        appdb_rollback($conn);
        appdb_close($conn);
        transactionsJsonResponse(409, ["success" => false, "message" => "Only pending or accepted transactions can be cancelled."]);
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
    $allowedFromSql = $action === "cancel" ? "status IN ('pending', 'accepted')" : "status = 'pending'";
    $updateStmt = appdb_prepare(
        $conn,
        "UPDATE marketplace_transactions
         SET status = ?, updated_at = CURRENT_TIMESTAMP{$acceptedAtSql}
         WHERE transaction_id = ? AND {$allowedFromSql}"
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

// Handle queued/backup buyers when an ongoing transaction completes, cancels, or is declined.
if ($txListingId > 0) {
    if ($action === "confirm_completion" && $nextStatus === "completed") {
        $waitStmt = appdb_prepare(
            $conn,
            "SELECT DISTINCT buyer_user_id
             FROM marketplace_transactions
             WHERE listing_id = ?
               AND status = 'pending'
               AND transaction_id <> ?
               AND buyer_user_id IS NOT NULL"
        );
        if ($waitStmt) {
            appdb_stmt_bind_param($waitStmt, "ii", $txListingId, $transactionId);
            if (appdb_stmt_execute($waitStmt)) {
                $wRes = appdb_stmt_get_result($waitStmt);
                if ($wRes) {
                    while ($wRow = appdb_fetch_assoc($wRes)) {
                        $uid = (int) $wRow["buyer_user_id"];
                        if ($uid > 0 && $uid !== $buyerUserId) {
                            $waitingBuyersToNotify[] = $uid;
                        }
                    }
                    appdb_free_result($wRes);
                }
            }
            appdb_stmt_close($waitStmt);
        }

        if (in_array($txType, ["Selling", "Trading"], true)) {
            $closeBackups = appdb_prepare(
                $conn,
                "UPDATE marketplace_transactions
                 SET status = 'declined', updated_at = CURRENT_TIMESTAMP
                 WHERE listing_id = ?
                   AND status = 'pending'
                   AND transaction_id <> ?"
            );
            if ($closeBackups) {
                appdb_stmt_bind_param($closeBackups, "ii", $txListingId, $transactionId);
                appdb_stmt_execute($closeBackups);
                appdb_stmt_close($closeBackups);
            }
            $backupNotificationMode = "completed_closed";
        } else {
            $backupNotificationMode = "completed_reusable";
        }
    } elseif ($action === "cancel" || $action === "decline") {
        $hasOtherAccepted = false;
        $accCheck = appdb_prepare(
            $conn,
            "SELECT 1 FROM marketplace_transactions WHERE listing_id = ? AND status = 'accepted' LIMIT 1"
        );
        if ($accCheck) {
            appdb_stmt_bind_param($accCheck, "i", $txListingId);
            if (appdb_stmt_execute($accCheck)) {
                appdb_stmt_store_result($accCheck);
                $hasOtherAccepted = appdb_stmt_num_rows($accCheck) > 0;
            }
            appdb_stmt_close($accCheck);
        }

        if (!$hasOtherAccepted) {
            // If an accepted tx was cancelled, notify all waiting pending buyers.
            // If a pending tx was cancelled/declined, notify backup buyers who queued behind it.
            $waitSql = $status === "accepted"
                ? "SELECT DISTINCT buyer_user_id
                   FROM marketplace_transactions
                   WHERE listing_id = ?
                     AND status = 'pending'
                     AND transaction_id <> ?
                     AND buyer_user_id IS NOT NULL"
                : "SELECT DISTINCT buyer_user_id
                   FROM marketplace_transactions
                   WHERE listing_id = ?
                     AND status = 'pending'
                     AND transaction_id > ?
                     AND buyer_user_id IS NOT NULL";
            $waitStmt = appdb_prepare($conn, $waitSql);
            if ($waitStmt) {
                appdb_stmt_bind_param($waitStmt, "ii", $txListingId, $transactionId);
                if (appdb_stmt_execute($waitStmt)) {
                    $wRes = appdb_stmt_get_result($waitStmt);
                    if ($wRes) {
                        while ($wRow = appdb_fetch_assoc($wRes)) {
                            $uid = (int) $wRow["buyer_user_id"];
                            if ($uid > 0 && $uid !== $buyerUserId) {
                                $waitingBuyersToNotify[] = $uid;
                            }
                        }
                        appdb_free_result($wRes);
                    }
                }
                appdb_stmt_close($waitStmt);
            }
            $backupNotificationMode = "fell_through";
        }
    }
}

if (!appdb_commit($conn)) {
    error_log("Unable to commit marketplace transaction update.");
    appdb_rollback($conn);
    appdb_close($conn);
    transactionsJsonResponse(500, ["success" => false, "message" => "Unable to update this transaction."]);
}

$txListingName = (string) ($transaction["listing_name_snapshot"] ?? "your listing");
if ($action === "accept" && $buyerUserId > 0) {
    createUserNotification(
        $conn,
        $buyerUserId,
        "transaction_accepted",
        "Transaction Request Accepted",
        "The seller accepted your transaction request for \"{$txListingName}\".",
        "transactions.php"
    );
} elseif ($action === "decline" && $buyerUserId > 0) {
    createUserNotification(
        $conn,
        $buyerUserId,
        "transaction_declined",
        "Transaction Request Declined",
        "The seller declined your transaction request for \"{$txListingName}\".",
        "transactions.php"
    );
} elseif ($action === "cancel" && $status === "accepted") {
    $otherPartyId = $viewerId === $sellerUserId ? $buyerUserId : $sellerUserId;
    if ($otherPartyId > 0) {
        $actorLabel = $viewerId === $sellerUserId ? "The seller" : "The buyer";
        createUserNotification(
            $conn,
            $otherPartyId,
            "transaction_cancelled",
            "Ongoing Transaction Cancelled",
            "{$actorLabel} cancelled the ongoing transaction for \"{$txListingName}\".",
            "transactions.php"
        );
    }
} elseif ($action === "confirm_completion" && $nextStatus === "completed") {
    $otherPartyId = $role === "buyer" ? $sellerUserId : $buyerUserId;
    if ($otherPartyId > 0) {
        createUserNotification(
            $conn,
            $otherPartyId,
            "transaction_completed",
            "Transaction Completed",
            "Your transaction for \"{$txListingName}\" is now complete. Your digital receipt is ready.",
            "transactions.php"
        );
    }
}

foreach (array_unique($waitingBuyersToNotify) as $waitingBuyerId) {
    if ($backupNotificationMode === "completed_closed") {
        createUserNotification(
            $conn,
            $waitingBuyerId,
            "transaction_item_completed",
            "Ongoing Transaction Completed",
            "The ongoing transaction for \"{$txListingName}\" was completed by another buyer, so your backup request has been closed.",
            "transactions.php"
        );
    } elseif ($backupNotificationMode === "completed_reusable") {
        createUserNotification(
            $conn,
            $waitingBuyerId,
            "transaction_available",
            "Previous Transaction Completed — Item Available",
            "The ongoing {$txType} transaction for \"{$txListingName}\" has finished. Your request is still pending and ready for the seller to review.",
            "transactions.php"
        );
    } elseif ($backupNotificationMode === "fell_through") {
        createUserNotification(
            $conn,
            $waitingBuyerId,
            "transaction_available",
            "Ongoing Transaction Did Not Complete",
            "The previous transaction for \"{$txListingName}\" did not go through. Your backup request is now open for the seller to accept.",
            "transactions.php"
        );
    }
}

appdb_close($conn);
$message = match ($action) {
    "accept" => "Request accepted. Both people can now confirm completion.",
    "decline" => "Request declined.",
    "cancel" => $status === "accepted"
        ? "Ongoing transaction cancelled."
        : "Request cancelled.",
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
