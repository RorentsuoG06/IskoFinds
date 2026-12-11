<?php
require_once __DIR__ . "/../../config/environment.php";
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/NexconnService.php";
require_once __DIR__ . "/../../src/Services/MarketplaceSchema.php";
require_once __DIR__ . "/../../src/Services/ChatSafetyService.php";

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, private");
header("Pragma: no-cache");

function nexconnJsonResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

ensureSessionStarted();
restoreRememberedSession();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    appdb_close($conn);
    nexconnJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

if (!isAuthenticated()) {
    appdb_close($conn);
    nexconnJsonResponse(401, ["success" => false, "message" => "Sign in to use chat."]);
}

if (!isValidCsrfToken($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    appdb_close($conn);
    nexconnJsonResponse(419, ["success" => false, "message" => "Refresh the page and try again."]);
}

$rawBody = file_get_contents("php://input");
$request = json_decode($rawBody ?: "", true);
if (!is_array($request)) {
    appdb_close($conn);
    nexconnJsonResponse(400, ["success" => false, "message" => "Invalid chat request."]);
}

$appKey = trim(appEnv("NEXCONN_APP_KEY"));
$appSecret = trim(appEnv("NEXCONN_APP_SECRET"));
$region = strtoupper(trim(appEnv("NEXCONN_REGION", "SG")));
$regions = [
    "SG" => ["https://api.sg-light-api.com", "SG"],
    "NA" => ["https://api.us-light-api.com", "NA"],
    "SA" => ["https://api.sau-light-api.com", "SA"]
];
if ($appKey === "" || $appSecret === "") {
    appdb_close($conn);
    nexconnJsonResponse(503, [
        "success" => false,
        "message" => "Nexconn is not configured. Add its App Key and App Secret to the server .env file."
    ]);
}
if (!isset($regions[$region])) {
    appdb_close($conn);
    nexconnJsonResponse(500, [
        "success" => false,
        "message" => "NEXCONN_REGION must be SG, NA, or SA."
    ]);
}

$userId = (int) $_SESSION["user_id"];
$nexconnUserId = nexconnUserId($conn, $userId);
if ($nexconnUserId === null) {
    appdb_close($conn);
    nexconnJsonResponse(500, [
        "success" => false,
        "message" => "Unable to link your account to Nexconn. Apply the chat database migration and try again."
    ]);
}

$nameStmt = appdb_prepare($conn, "SELECT full_name FROM users WHERE user_id = ? LIMIT 1");
if (!$nameStmt) {
    error_log("Unable to prepare Nexconn display-name lookup.");
    appdb_close($conn);
    nexconnJsonResponse(500, ["success" => false, "message" => "Unable to prepare your chat account."]);
}
appdb_stmt_bind_param($nameStmt, "i", $userId);
if (!appdb_stmt_execute($nameStmt)) {
    error_log("Unable to look up Nexconn display name: " . appdb_stmt_error($nameStmt));
    appdb_stmt_close($nameStmt);
    appdb_close($conn);
    nexconnJsonResponse(500, ["success" => false, "message" => "Unable to prepare your chat account."]);
}
$displayName = "";
appdb_stmt_bind_result($nameStmt, $displayName);
$nameFound = appdb_stmt_fetch($nameStmt);
appdb_stmt_close($nameStmt);
if (!$nameFound || trim($displayName) === "") {
    appdb_close($conn);
    nexconnJsonResponse(500, ["success" => false, "message" => "Your account name is unavailable."]);
}

$peer = null;
$listingContext = null;
$listingId = null;
$transactionId = null;
$targetPeerUserId = null;
if (array_key_exists("transaction_id", $request)) {
    $transactionId = filter_var($request["transaction_id"], FILTER_VALIDATE_INT);
    if ($transactionId === false || $transactionId < 1) {
        appdb_close($conn);
        nexconnJsonResponse(422, ["success" => false, "message" => "That transaction cannot be opened in chat."]);
    }
} elseif (array_key_exists("listing_id", $request)) {
    $listingId = filter_var($request["listing_id"], FILTER_VALIDATE_INT);
    if ($listingId === false || $listingId < 1) {
        appdb_close($conn);
        nexconnJsonResponse(422, ["success" => false, "message" => "That listing cannot be contacted."]);
    }
} elseif (array_key_exists("peer_user_id", $request)) {
    $targetPeerUserId = filter_var($request["peer_user_id"], FILTER_VALIDATE_INT);
    if ($targetPeerUserId === false || $targetPeerUserId < 1) {
        appdb_close($conn);
        nexconnJsonResponse(422, ["success" => false, "message" => "That user cannot be contacted."]);
    }
}

if ($transactionId !== null) {
    $txStmt = appdb_prepare(
        $conn,
        "SELECT t.transaction_id, t.listing_id, t.listing_name_snapshot, t.listing_image_snapshot,
                t.transaction_type, t.price_snapshot, t.status,
                t.buyer_user_id, t.seller_user_id,
                c.name AS category, cond.name AS item_condition,
                l.approval_status AS listing_approval_status
         FROM marketplace_transactions t
         LEFT JOIN marketplace_listings l ON l.listing_id = t.listing_id
         LEFT JOIN listing_categories c ON c.category_id = l.category_id
         LEFT JOIN listing_conditions cond ON cond.condition_id = l.condition_id
         WHERE t.transaction_id = ?
         LIMIT 1"
    );
    if (!$txStmt) {
        error_log("Unable to prepare Nexconn transaction lookup.");
        appdb_close($conn);
        nexconnJsonResponse(500, ["success" => false, "message" => "Unable to open this transaction chat."]);
    }
    appdb_stmt_bind_param($txStmt, "i", $transactionId);
    if (!appdb_stmt_execute($txStmt)) {
        error_log("Unable to look up Nexconn transaction: " . appdb_stmt_error($txStmt));
        appdb_stmt_close($txStmt);
        appdb_close($conn);
        nexconnJsonResponse(500, ["success" => false, "message" => "Unable to open this transaction chat."]);
    }
    $txRes = appdb_stmt_get_result($txStmt);
    $txRow = $txRes ? appdb_fetch_assoc($txRes) : null;
    if ($txRes) {
        appdb_free_result($txRes);
    }
    appdb_stmt_close($txStmt);

    if (!$txRow) {
        appdb_close($conn);
        nexconnJsonResponse(404, ["success" => false, "message" => "Transaction not found."]);
    }

    $buyerUserId = $txRow["buyer_user_id"] !== null ? (int) $txRow["buyer_user_id"] : 0;
    $sellerUserId = $txRow["seller_user_id"] !== null ? (int) $txRow["seller_user_id"] : 0;
    if ($buyerUserId !== $userId && $sellerUserId !== $userId) {
        appdb_close($conn);
        nexconnJsonResponse(403, ["success" => false, "message" => "You cannot open chat for this transaction."]);
    }

    $isBuyer = $buyerUserId === $userId;
    $counterpartyId = $isBuyer ? $sellerUserId : $buyerUserId;
    if ($counterpartyId < 1 || $counterpartyId === $userId) {
        appdb_close($conn);
        nexconnJsonResponse(404, ["success" => false, "message" => "The other user account is no longer available."]);
    }

    ensureChatSafetySchema($conn);
    if (isChatBlockedBetween($conn, $userId, $counterpartyId)) {
        appdb_close($conn);
        nexconnJsonResponse(403, [
            "success" => false,
            "message" => "You cannot message this user because one of you has blocked the other."
        ]);
    }

    $cpStmt = appdb_prepare(
        $conn,
        "SELECT full_name, username, avatar_path FROM users WHERE user_id = ? LIMIT 1"
    );
    if (!$cpStmt) {
        error_log("Unable to prepare Nexconn transaction peer lookup.");
        appdb_close($conn);
        nexconnJsonResponse(500, ["success" => false, "message" => "Unable to open this transaction chat."]);
    }
    appdb_stmt_bind_param($cpStmt, "i", $counterpartyId);
    if (!appdb_stmt_execute($cpStmt)) {
        error_log("Unable to look up Nexconn transaction peer: " . appdb_stmt_error($cpStmt));
        appdb_stmt_close($cpStmt);
        appdb_close($conn);
        nexconnJsonResponse(500, ["success" => false, "message" => "Unable to open this transaction chat."]);
    }
    $peerName = "";
    $peerUsername = "";
    $peerAvatar = null;
    appdb_stmt_bind_result($cpStmt, $peerName, $peerUsername, $peerAvatar);
    $peerFound = appdb_stmt_fetch($cpStmt);
    appdb_stmt_close($cpStmt);

    if (!$peerFound) {
        appdb_close($conn);
        nexconnJsonResponse(404, ["success" => false, "message" => "The other user account is no longer available."]);
    }

    $peerNexconnId = nexconnUserId($conn, $counterpartyId);
    if ($peerNexconnId === null) {
        appdb_close($conn);
        nexconnJsonResponse(500, ["success" => false, "message" => "Unable to link this user to Nexconn."]);
    }

    $peerDisplayName = nexconnDisplayName($peerName !== "" ? $peerName : $peerUsername);
    $peer = [
        "userId" => $peerNexconnId,
        "appUserId" => (int) $counterpartyId,
        "name" => $peerDisplayName,
        "username" => (string) $peerUsername,
        "avatarUrl" => is_string($peerAvatar) && trim($peerAvatar) !== "" ? ltrim(trim($peerAvatar), "/") : null
    ];

    $hasPublicListing = $txRow["listing_id"] !== null
        && (string) ($txRow["listing_approval_status"] ?? "") === "approved"
        && !((string) $txRow["status"] === "completed" && in_array((string) $txRow["transaction_type"], ["Selling", "Trading"], true));
    $txImg = trim((string) ($txRow["listing_image_snapshot"] ?? ""));
    $listingContext = [
        "listingId" => $hasPublicListing ? (int) $txRow["listing_id"] : null,
        "transactionId" => (int) $txRow["transaction_id"],
        "transactionStatus" => (string) $txRow["status"],
        "viewerRole" => $isBuyer ? "buyer" : "seller",
        "peerRoleLabel" => $isBuyer ? "Seller" : "Buyer",
        "name" => (string) $txRow["listing_name_snapshot"],
        "price" => (float) $txRow["price_snapshot"],
        "transactionType" => (string) ($txRow["transaction_type"] ?: "Selling"),
        "category" => (string) ($txRow["category"] ?? ""),
        "condition" => (string) ($txRow["item_condition"] ?? ""),
        "image" => $txImg !== "" ? ltrim($txImg, "/") : "images/no-image.jpg",
        "sellerName" => $peerDisplayName,
        "sellerUsername" => (string) $peerUsername
    ];
} elseif ($listingId !== null) {
    $peerStmt = appdb_prepare(
        $conn,
        "SELECT l.seller_user_id, l.name, l.price, tt.name AS transaction_type,
                c.name AS category, cond.name AS item_condition,
                COALESCE(
                    (SELECT i.image_path
                     FROM marketplace_listing_images i
                     WHERE i.listing_id = l.listing_id
                     ORDER BY i.sort_order ASC, i.image_id ASC
                     LIMIT 1),
                    'images/no-image.jpg'
                ) AS image_path,
                u.full_name, u.username, u.avatar_path
         FROM marketplace_listings l
         INNER JOIN users u ON u.user_id = l.seller_user_id
         INNER JOIN listing_categories c ON c.category_id = l.category_id
         INNER JOIN listing_conditions cond ON cond.condition_id = l.condition_id
         INNER JOIN transaction_types tt ON tt.transaction_type_id = l.transaction_type_id
         WHERE l.listing_id = ? AND l.approval_status = 'approved'
         LIMIT 1"
    );
    if (!$peerStmt) {
        error_log("Unable to prepare Nexconn listing lookup.");
        appdb_close($conn);
        nexconnJsonResponse(500, ["success" => false, "message" => "Unable to open this seller chat."]);
    }

    appdb_stmt_bind_param($peerStmt, "i", $listingId);
    if (!appdb_stmt_execute($peerStmt)) {
        error_log("Unable to look up Nexconn listing seller: " . appdb_stmt_error($peerStmt));
        appdb_stmt_close($peerStmt);
        appdb_close($conn);
        nexconnJsonResponse(500, ["success" => false, "message" => "Unable to open this seller chat."]);
    }

    $peerUserId = 0;
    $listingName = "";
    $listingPrice = 0.0;
    $listingTxType = "Selling";
    $listingCategory = "";
    $listingCondition = "";
    $listingImage = "";
    $peerName = "";
    $peerUsername = "";
    $peerAvatar = null;
    appdb_stmt_bind_result(
        $peerStmt,
        $peerUserId,
        $listingName,
        $listingPrice,
        $listingTxType,
        $listingCategory,
        $listingCondition,
        $listingImage,
        $peerName,
        $peerUsername,
        $peerAvatar
    );
    $peerFound = appdb_stmt_fetch($peerStmt);
    appdb_stmt_close($peerStmt);
    if (!$peerFound) {
        appdb_close($conn);
        nexconnJsonResponse(404, ["success" => false, "message" => "This listing is no longer available."]);
    }
    if ((int) $peerUserId === $userId) {
        appdb_close($conn);
        nexconnJsonResponse(422, ["success" => false, "message" => "You cannot start a chat with yourself."]);
    }

    ensureChatSafetySchema($conn);
    if (isChatBlockedBetween($conn, $userId, (int) $peerUserId)) {
        appdb_close($conn);
        nexconnJsonResponse(403, [
            "success" => false,
            "message" => "You cannot message this user because one of you has blocked the other."
        ]);
    }

    $peerNexconnId = nexconnUserId($conn, (int) $peerUserId);
    if ($peerNexconnId === null) {
        appdb_close($conn);
        nexconnJsonResponse(500, ["success" => false, "message" => "Unable to link the seller to Nexconn."]);
    }
    $peer = [
        "userId" => $peerNexconnId,
        "appUserId" => (int) $peerUserId,
        "name" => nexconnDisplayName($peerName),
        "username" => (string) $peerUsername,
        "avatarUrl" => is_string($peerAvatar) && trim($peerAvatar) !== "" ? ltrim(trim($peerAvatar), "/") : null
    ];
    $listingIsInProcess = false;
    $viewerHasActiveTx = false;
    $txCheckStmt = appdb_prepare(
        $conn,
        "SELECT buyer_user_id
         FROM marketplace_transactions
         WHERE listing_id = ?
           AND status IN ('pending', 'accepted')"
    );
    if ($txCheckStmt) {
        appdb_stmt_bind_param($txCheckStmt, "i", $listingId);
        if (appdb_stmt_execute($txCheckStmt)) {
            $txCheckRes = appdb_stmt_get_result($txCheckStmt);
            if ($txCheckRes) {
                while ($txCheckRow = appdb_fetch_assoc($txCheckRes)) {
                    $listingIsInProcess = true;
                    if ($txCheckRow["buyer_user_id"] !== null && (int) $txCheckRow["buyer_user_id"] === $userId) {
                        $viewerHasActiveTx = true;
                    }
                }
                appdb_free_result($txCheckRes);
            }
        }
        appdb_stmt_close($txCheckStmt);
    }

    $listingContext = [
        "listingId" => (int) $listingId,
        "name" => (string) $listingName,
        "price" => (float) $listingPrice,
        "transactionType" => (string) ($listingTxType ?: "Selling"),
        "category" => (string) $listingCategory,
        "condition" => (string) $listingCondition,
        "image" => trim((string) $listingImage) !== "" ? ltrim(trim((string) $listingImage), "/") : "images/no-image.jpg",
        "sellerName" => nexconnDisplayName($peerName),
        "sellerUsername" => (string) $peerUsername,
        "isInProcess" => $listingIsInProcess,
        "viewerHasActiveTransaction" => $viewerHasActiveTx
    ];
} elseif ($targetPeerUserId !== null) {
    if ((int) $targetPeerUserId === $userId) {
        appdb_close($conn);
        nexconnJsonResponse(422, ["success" => false, "message" => "You cannot start a chat with yourself."]);
    }

    ensureChatSafetySchema($conn);
    if (isChatBlockedBetween($conn, $userId, (int) $targetPeerUserId)) {
        appdb_close($conn);
        nexconnJsonResponse(403, [
            "success" => false,
            "message" => "You cannot message this user because one of you has blocked the other."
        ]);
    }

    $directPeerStmt = appdb_prepare(
        $conn,
        "SELECT full_name, username, avatar_path FROM users WHERE user_id = ? LIMIT 1"
    );
    if (!$directPeerStmt) {
        error_log("Unable to prepare Nexconn direct peer lookup.");
        appdb_close($conn);
        nexconnJsonResponse(500, ["success" => false, "message" => "Unable to open this conversation."]);
    }
    appdb_stmt_bind_param($directPeerStmt, "i", $targetPeerUserId);
    if (!appdb_stmt_execute($directPeerStmt)) {
        error_log("Unable to look up Nexconn direct peer: " . appdb_stmt_error($directPeerStmt));
        appdb_stmt_close($directPeerStmt);
        appdb_close($conn);
        nexconnJsonResponse(500, ["success" => false, "message" => "Unable to open this conversation."]);
    }
    $peerName = "";
    $peerUsername = "";
    $peerAvatar = null;
    appdb_stmt_bind_result($directPeerStmt, $peerName, $peerUsername, $peerAvatar);
    $peerFound = appdb_stmt_fetch($directPeerStmt);
    appdb_stmt_close($directPeerStmt);

    if (!$peerFound) {
        appdb_close($conn);
        nexconnJsonResponse(404, ["success" => false, "message" => "This user account is no longer available."]);
    }

    $peerNexconnId = nexconnUserId($conn, (int) $targetPeerUserId);
    if ($peerNexconnId === null) {
        appdb_close($conn);
        nexconnJsonResponse(500, ["success" => false, "message" => "Unable to link this user to Nexconn."]);
    }

    $peer = [
        "userId" => $peerNexconnId,
        "appUserId" => (int) $targetPeerUserId,
        "name" => nexconnDisplayName($peerName !== "" ? $peerName : $peerUsername),
        "username" => (string) $peerUsername,
        "avatarUrl" => is_string($peerAvatar) && trim($peerAvatar) !== "" ? ltrim(trim($peerAvatar), "/") : null
    ];
}

appdb_close($conn);

$nonce = bin2hex(random_bytes(9));
$timestamp = (string) floor(microtime(true) * 1000);
$signature = sha1($appSecret . $nonce . $timestamp);
$requestId = bin2hex(random_bytes(16));
$payload = json_encode([
    "userId" => $nexconnUserId,
    "name" => nexconnDisplayName($displayName)
]);
if ($payload === false) {
    error_log("Unable to encode Nexconn token request.");
    nexconnJsonResponse(500, ["success" => false, "message" => "Unable to prepare your chat account."]);
}

$curl = curl_init($regions[$region][0] . "/v4/auth/access-token/issue");
if ($curl === false) {
    error_log("Unable to initialize the Nexconn token request.");
    nexconnJsonResponse(500, ["success" => false, "message" => "Unable to connect to the chat service."]);
}

curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => [
        "App-Key: " . $appKey,
        "Nonce: " . $nonce,
        "Timestamp: " . $timestamp,
        "Signature: " . $signature,
        "X-Request-ID: " . $requestId,
        "Content-Type: application/json"
    ],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_TIMEOUT => 8,
    CURLOPT_FOLLOWLOCATION => false
]);
$responseBody = curl_exec($curl);
$httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
$curlError = curl_error($curl);
curl_close($curl);

$response = is_string($responseBody) ? json_decode($responseBody, true) : null;
$accessToken = is_array($response)
    ? ($response["result"]["accessToken"] ?? null)
    : null;
if (
    $responseBody === false ||
    $httpStatus < 200 ||
    $httpStatus >= 300 ||
    !is_array($response) ||
    (int) ($response["code"] ?? -1) !== 0 ||
    ($response["result"]["userId"] ?? null) !== $nexconnUserId ||
    !is_string($accessToken) ||
    $accessToken === ""
) {
    error_log(
        "Nexconn token request failed (HTTP {$httpStatus}, service code " .
        (is_array($response) ? (string) ($response["code"] ?? "unknown") : "unavailable") .
        ($curlError !== "" ? ", cURL error" : "") . ")."
    );
    nexconnJsonResponse(502, [
        "success" => false,
        "message" => "Nexconn could not create a chat session. Check the server configuration and try again."
    ]);
}

$result = [
    "success" => true,
    "appKey" => $appKey,
    "region" => $regions[$region][1],
    "token" => $accessToken,
    "userId" => $nexconnUserId
];
if ($peer !== null) {
    $result["peer"] = $peer;
}
if ($listingContext !== null) {
    $result["listing"] = $listingContext;
}
nexconnJsonResponse(200, $result);
