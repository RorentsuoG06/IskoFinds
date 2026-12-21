<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/NexconnService.php";
require_once __DIR__ . "/../../src/Services/MarketplaceSchema.php";
require_once __DIR__ . "/../../src/Services/ChatSafetyService.php";
require_once __DIR__ . "/../../src/Services/StorageService.php";

header("Content-Type: application/json; charset=UTF-8");

function productsJsonResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function productsBindQueryParams(AppDatabaseStatement $statement, string $types, array &$params): bool
{
    if ($types === "") {
        return true;
    }

    $arguments = [$types];
    foreach ($params as &$param) {
        $arguments[] = &$param;
    }
    unset($param);

    return call_user_func_array([$statement, "bind_param"], $arguments);
}

function removeUploadedProductImage(string $imagePath): void
{
    storageDeleteImage($imagePath);
}

function cleanupUploadedProductUrls(array $urls): void
{
    foreach ($urls as $url) {
        if (is_string($url) && $url !== "") {
            storageDeleteImage($url);
        }
    }
}

function fetchSellerApprovalStatusCounts(AppDatabaseConnection $conn, int $sellerUserId): array
{
    $counts = [
        "all" => 0,
        "pending" => 0,
        "approved" => 0,
        "rejected" => 0,
    ];

    $stmt = appdb_prepare(
        $conn,
        "SELECT approval_status, COUNT(*) AS cnt
         FROM marketplace_listings
         WHERE seller_user_id = ?
         GROUP BY approval_status"
    );
    if (!$stmt) {
        return $counts;
    }

    appdb_stmt_bind_param($stmt, "i", $sellerUserId);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return $counts;
    }

    $result = appdb_stmt_get_result($stmt);
    if ($result) {
        while ($row = appdb_fetch_assoc($result)) {
            $statusKey = (string) ($row["approval_status"] ?? "");
            $cnt = (int) ($row["cnt"] ?? 0);
            if (isset($counts[$statusKey])) {
                $counts[$statusKey] = $cnt;
            }
            $counts["all"] += $cnt;
        }
        appdb_free_result($result);
    }
    appdb_stmt_close($stmt);
    return $counts;
}

function resolveListingLookupId(AppDatabaseConnection $conn, string $table, string $idColumn, string $name): ?int
{
    $allowed = [
        "listing_categories" => "category_id",
        "listing_conditions" => "condition_id",
        "transaction_types" => "transaction_type_id",
    ];
    if (!isset($allowed[$table]) || $allowed[$table] !== $idColumn) {
        return null;
    }

    $stmt = appdb_prepare($conn, "SELECT {$idColumn} FROM {$table} WHERE name = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }
    appdb_stmt_bind_param($stmt, "s", $name);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return null;
    }
    $id = 0;
    appdb_stmt_bind_result($stmt, $id);
    $found = appdb_stmt_fetch($stmt);
    appdb_stmt_close($stmt);
    return $found ? (int) $id : null;
}

function productsTransactionSchemaReady(AppDatabaseConnection $conn): ?bool
{
    $isPostgres = $conn->driver() === "pgsql";
    $stmt = appdb_prepare(
        $conn,
        $isPostgres
        ? "SELECT to_regclass('public.marketplace_transactions') IS NOT NULL AS available"
        : "SHOW TABLES LIKE ?"
    );
    if (!$stmt) {
        error_log("Unable to prepare marketplace transaction schema check.");
        return null;
    }

    if (!$isPostgres) {
        $tableName = "marketplace_transactions";
        appdb_stmt_bind_param($stmt, "s", $tableName);
    }
    if (!appdb_stmt_execute($stmt)) {
        error_log("Unable to check marketplace transaction schema: " . appdb_stmt_error($stmt));
        appdb_stmt_close($stmt);
        return null;
    }

    if ($isPostgres) {
        $result = appdb_stmt_get_result($stmt);
        $row = $result ? appdb_fetch_assoc($result) : null;
        if ($result) {
            appdb_free_result($result);
        }
        appdb_stmt_close($stmt);
        if ($row === null || !array_key_exists("available", $row)) {
            error_log("Unable to read marketplace transaction schema status.");
            return null;
        }
        return in_array($row["available"], [true, 1, "1", "t", "true"], true);
    }

    appdb_stmt_store_result($stmt);
    $ready = appdb_stmt_num_rows($stmt) > 0;
    appdb_stmt_close($stmt);
    return $ready;
}

/**
 * Normalizes $_FILES["images"] (multi-upload) or $_FILES["image"] (single upload)
 * into a flat list of file arrays.
 */
function collectUploadedProductImages(): array
{
    $collected = [];

    if (isset($_FILES["images"]) && is_array($_FILES["images"]["name"] ?? null)) {
        $names = $_FILES["images"]["name"];
        $count = count($names);
        for ($i = 0; $i < $count; $i++) {
            $err = (int) ($_FILES["images"]["error"][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $collected[] = [
                "name" => $_FILES["images"]["name"][$i] ?? "",
                "type" => $_FILES["images"]["type"][$i] ?? "",
                "tmp_name" => $_FILES["images"]["tmp_name"][$i] ?? "",
                "error" => $err,
                "size" => (int) ($_FILES["images"]["size"][$i] ?? 0),
            ];
        }
    }

    if ($collected === [] && isset($_FILES["image"]) && is_array($_FILES["image"])) {
        $err = (int) ($_FILES["image"]["error"] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_NO_FILE) {
            $collected[] = [
                "name" => $_FILES["image"]["name"] ?? "",
                "type" => $_FILES["image"]["type"] ?? "",
                "tmp_name" => $_FILES["image"]["tmp_name"] ?? "",
                "error" => $err,
                "size" => (int) ($_FILES["image"]["size"] ?? 0),
            ];
        }
    }

    return $collected;
}

function fetchListingImagesMap(AppDatabaseConnection $conn, array $listingIds): array
{
    if ($listingIds === []) {
        return [];
    }

    $placeholders = implode(",", array_fill(0, count($listingIds), "?"));
    $types = str_repeat("i", count($listingIds));
    $stmt = appdb_prepare(
        $conn,
        "SELECT listing_id, image_path
         FROM marketplace_listing_images
         WHERE listing_id IN ($placeholders)
         ORDER BY sort_order ASC, image_id ASC"
    );
    if (!$stmt) {
        return [];
    }

    productsBindQueryParams($stmt, $types, $listingIds);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return [];
    }

    $result = appdb_stmt_get_result($stmt);
    $map = [];
    if ($result) {
        while ($row = appdb_fetch_assoc($result)) {
            $lid = (int) $row["listing_id"];
            $map[$lid][] = (string) $row["image_path"];
        }
        appdb_free_result($result);
    }
    appdb_stmt_close($stmt);
    return $map;
}

function fetchSellerRatingsMap(AppDatabaseConnection $conn, array $sellerIds): array
{
    if ($sellerIds === []) {
        return [];
    }

    $sellerIds = array_values(array_unique(array_map("intval", $sellerIds)));
    $placeholders = implode(",", array_fill(0, count($sellerIds), "?"));
    $types = str_repeat("i", count($sellerIds));
    $ratingSql = $conn->driver() === "pgsql"
        ? "SELECT seller_user_id, avg_rating, rating_count
           FROM vw_seller_rating_summary
           WHERE seller_user_id IN ($placeholders)"
        : "SELECT seller_user_id, AVG(rating) AS avg_rating, COUNT(*) AS rating_count
           FROM marketplace_seller_ratings
           WHERE seller_user_id IN ($placeholders)
           GROUP BY seller_user_id";
    $stmt = appdb_prepare($conn, $ratingSql);
    if (!$stmt) {
        return [];
    }

    productsBindQueryParams($stmt, $types, $sellerIds);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return [];
    }

    $result = appdb_stmt_get_result($stmt);
    $map = [];
    if ($result) {
        while ($row = appdb_fetch_assoc($result)) {
            $sid = (int) $row["seller_user_id"];
            $map[$sid] = [
                "avg" => round((float) $row["avg_rating"], 1),
                "count" => (int) $row["rating_count"],
            ];
        }
        appdb_free_result($result);
    }
    appdb_stmt_close($stmt);
    return $map;
}

function fetchActiveTransactionsMap(AppDatabaseConnection $conn, array $listingIds, int $viewerId = 0): array
{
    if ($listingIds === []) {
        return [];
    }

    $listingIds = array_values(array_unique(array_map("intval", $listingIds)));
    $placeholders = implode(",", array_fill(0, count($listingIds), "?"));
    $types = str_repeat("i", count($listingIds));
    $stmt = appdb_prepare(
        $conn,
        "SELECT transaction_id, listing_id, status, buyer_user_id
         FROM marketplace_transactions
         WHERE listing_id IN ($placeholders)
           AND status IN ('pending', 'accepted')
         ORDER BY CASE WHEN status = 'accepted' THEN 0 ELSE 1 END, transaction_id ASC"
    );
    if (!$stmt) {
        return [];
    }

    productsBindQueryParams($stmt, $types, $listingIds);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        return [];
    }

    $result = appdb_stmt_get_result($stmt);
    $map = [];
    if ($result) {
        while ($row = appdb_fetch_assoc($result)) {
            $lid = (int) $row["listing_id"];
            $txStatus = (string) $row["status"];
            $txBuyerId = $row["buyer_user_id"] !== null ? (int) $row["buyer_user_id"] : 0;
            if (!isset($map[$lid])) {
                $map[$lid] = [
                    "primaryStatus" => $txStatus,
                    "activeCount" => 0,
                    "viewerHasActive" => false,
                    "viewerStatus" => null,
                    "viewerIsQueued" => false,
                ];
            }
            $positionIndex = $map[$lid]["activeCount"];
            $map[$lid]["activeCount"]++;
            if ($txStatus === "accepted") {
                $map[$lid]["primaryStatus"] = "accepted";
            }
            if ($viewerId > 0 && $txBuyerId === $viewerId && !$map[$lid]["viewerHasActive"]) {
                $map[$lid]["viewerHasActive"] = true;
                $map[$lid]["viewerStatus"] = $txStatus;
                $map[$lid]["viewerIsQueued"] = ($txStatus === "pending" && $positionIndex > 0);
            }
        }
        appdb_free_result($result);
    }
    appdb_stmt_close($stmt);
    return $map;
}

ensureSessionStarted();
restoreRememberedSession();
ensureMarketplaceFeatureSchema($conn);

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $mineParam = (string) ($_GET["mine"] ?? "0");
    if (!in_array($mineParam, ["0", "1"], true)) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "Invalid listing filter."]);
    }

    $viewerId = isset($_SESSION["user_id"]) ? (int) $_SESSION["user_id"] : 0;
    $mineOnly = $mineParam === "1";
    if ($mineOnly && !isAuthenticated()) {
        appdb_close($conn);
        productsJsonResponse(401, ["success" => false, "message" => "Sign in to view your listings."]);
    }

    $transactionsEnabled = productsTransactionSchemaReady($conn);
    if ($transactionsEnabled === null) {
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to verify transaction setup."]);
    }

    $search = trim((string) ($_GET["q"] ?? ""));
    $category = trim((string) ($_GET["category"] ?? "all"));
    $transactionType = trim((string) ($_GET["transaction_type"] ?? "all"));
    $condition = trim((string) ($_GET["condition"] ?? "all"));
    $sellerIdRaw = $_GET["seller_id"] ?? null;
    $sellerIdFilter = null;
    if ($sellerIdRaw !== null && $sellerIdRaw !== "") {
        $parsedSellerId = filter_var($sellerIdRaw, FILTER_VALIDATE_INT);
        if ($parsedSellerId === false || $parsedSellerId < 1) {
            appdb_close($conn);
            productsJsonResponse(422, ["success" => false, "message" => "Invalid seller filter."]);
        }
        $sellerIdFilter = (int) $parsedSellerId;
    }
    $approvalStatusFilter = trim((string) ($_GET["approval_status"] ?? "all"));
    $sort = (string) ($_GET["sort"] ?? "default");
    $page = filter_var($_GET["page"] ?? 1, FILTER_VALIDATE_INT);
    $perPage = filter_var($_GET["per_page"] ?? 12, FILTER_VALIDATE_INT);
    $categories = ["Books", "Uniforms", "Electronics", "School Supplies", "Others"];
    $transactionTypes = ["Selling", "Trading", "Renting", "Borrowing"];
    $conditions = ["New", "Like New", "Good", "Fair"];
    $approvalStatuses = ["all", "pending", "approved", "rejected"];
    $useCatalogView = $conn->driver() === "pgsql";
    $condCol = $useCatalogView ? "l.item_condition" : "cond.name";
    $catCol = $useCatalogView ? "l.category" : "c.name";
    $txCol = $useCatalogView ? "l.transaction_type" : "tt.name";
    $sellerCol = $useCatalogView ? "l.seller" : "u.full_name";
    $sortOptions = [
        "default" => "l.created_at DESC, l.listing_id DESC",
        "low" => "l.price ASC, l.listing_id DESC",
        "high" => "l.price DESC, l.listing_id DESC",
        "condition_best" => "CASE {$condCol} WHEN 'New' THEN 1 WHEN 'Like New' THEN 2 WHEN 'Good' THEN 3 WHEN 'Fair' THEN 4 ELSE 5 END ASC, l.created_at DESC, l.listing_id DESC",
        "condition_fair" => "CASE {$condCol} WHEN 'Fair' THEN 1 WHEN 'Good' THEN 2 WHEN 'Like New' THEN 3 WHEN 'New' THEN 4 ELSE 5 END ASC, l.created_at DESC, l.listing_id DESC",
        "name" => "l.name ASC, l.listing_id DESC"
    ];

    if (
        strlen($search) > 480 ||
        preg_match('//u', $search) !== 1 ||
        ($category !== "" && $category !== "all" && !in_array($category, $categories, true)) ||
        ($transactionType !== "" && $transactionType !== "all" && !in_array($transactionType, $transactionTypes, true)) ||
        ($condition !== "" && $condition !== "all" && !in_array($condition, $conditions, true)) ||
        !in_array($approvalStatusFilter, $approvalStatuses, true) ||
        !isset($sortOptions[$sort]) ||
        $page === false ||
        $page < 1 ||
        $perPage === false ||
        $perPage < 1 ||
        $perPage > 48
    ) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "Invalid listing search or page."]);
    }

    $filters = [];
    $filterParams = [];
    $filterTypes = "";
    if (!$mineOnly) {
        $filters[] = "l.approval_status = 'approved'";
        if ($viewerId > 0) {
            $filters[] = sqlNotBlockedBetween("l.seller_user_id");
            array_push($filterParams, $viewerId, $viewerId);
            $filterTypes .= "ii";
        }
    }
    if (!$mineOnly && $transactionsEnabled) {
        $filters[] = "NOT EXISTS (
            SELECT 1
            FROM marketplace_transactions AS transaction_record
            WHERE transaction_record.listing_id = l.listing_id
              AND transaction_record.status = 'completed'
              AND transaction_record.transaction_type IN ('Selling', 'Trading')
        )";
    }
    if ($mineOnly) {
        $filters[] = "l.seller_user_id = ?";
        $filterParams[] = $viewerId;
        $filterTypes .= "i";
        if ($approvalStatusFilter !== "all") {
            $filters[] = "l.approval_status = ?";
            $filterParams[] = $approvalStatusFilter;
            $filterTypes .= "s";
        }
    } elseif ($sellerIdFilter !== null) {
        $filters[] = "l.seller_user_id = ?";
        $filterParams[] = $sellerIdFilter;
        $filterTypes .= "i";
    }
    if ($category !== "" && $category !== "all") {
        $filters[] = "{$catCol} = ?";
        $filterParams[] = $category;
        $filterTypes .= "s";
    }
    if ($transactionType !== "" && $transactionType !== "all") {
        $filters[] = "{$txCol} = ?";
        $filterParams[] = $transactionType;
        $filterTypes .= "s";
    }
    if ($condition !== "" && $condition !== "all") {
        $filters[] = "{$condCol} = ?";
        $filterParams[] = $condition;
        $filterTypes .= "s";
    }
    if ($search !== "") {
        $filters[] = "(LOWER(l.name) LIKE LOWER(?) OR LOWER(l.description) LIKE LOWER(?) OR LOWER({$sellerCol}) LIKE LOWER(?))";
        $like = "%" . $search . "%";
        array_push($filterParams, $like, $like, $like);
        $filterTypes .= "sss";
    }

    $whereSql = $filters === [] ? "" : " WHERE " . implode(" AND ", $filters);
    $fromSql = $useCatalogView
        ? " FROM vw_marketplace_listings_catalog l"
        : " FROM marketplace_listings l
                 INNER JOIN users u ON u.user_id = l.seller_user_id
                 INNER JOIN listing_categories c ON c.category_id = l.category_id
                 INNER JOIN listing_conditions cond ON cond.condition_id = l.condition_id
                 INNER JOIN transaction_types tt ON tt.transaction_type_id = l.transaction_type_id";
    $countStmt = appdb_prepare($conn, "SELECT COUNT(*)" . $fromSql . $whereSql);
    if (!$countStmt || !productsBindQueryParams($countStmt, $filterTypes, $filterParams)) {
        error_log("Unable to prepare marketplace listing count.");
        if ($countStmt) {
            appdb_stmt_close($countStmt);
        }
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to load listings."]);
    }
    if (!appdb_stmt_execute($countStmt)) {
        error_log("Unable to count marketplace listings: " . appdb_stmt_error($countStmt));
        appdb_stmt_close($countStmt);
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to load listings."]);
    }

    $total = 0;
    appdb_stmt_bind_result($countStmt, $total);
    appdb_stmt_fetch($countStmt);
    appdb_stmt_close($countStmt);

    $total = (int) $total;
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;
    $queryParams = array_merge($filterParams, [$perPage, $offset]);
    $queryTypes = $filterTypes . "ii";
    $selectSql = $useCatalogView
        ? "SELECT l.listing_id, l.seller_user_id, l.name, l.price,
                  l.transaction_type, l.category, l.item_condition, l.description,
                  l.approval_status, l.approval_note, l.reviewed_at, l.view_count,
                  l.seller, l.seller_username, l.seller_avatar, l.seller_nexconn_id"
        : "SELECT l.listing_id, l.seller_user_id, l.name, l.price,
                  tt.name AS transaction_type, c.name AS category,
                  cond.name AS item_condition, l.description,
                  l.approval_status, l.approval_note, l.reviewed_at, 0 AS view_count,
                  u.full_name AS seller,
                  u.username AS seller_username,
                  u.avatar_path AS seller_avatar,
                  u.nexconn_user_id AS seller_nexconn_id";
    $query = $selectSql
        . $fromSql . $whereSql .
        " ORDER BY " . $sortOptions[$sort] . " LIMIT ? OFFSET ?";
    $listStmt = appdb_prepare($conn, $query);
    if (!$listStmt || !productsBindQueryParams($listStmt, $queryTypes, $queryParams)) {
        error_log("Unable to prepare marketplace listing page.");
        if ($listStmt) {
            appdb_stmt_close($listStmt);
        }
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to load listings."]);
    }
    if (!appdb_stmt_execute($listStmt)) {
        error_log("Unable to load marketplace listing page: " . appdb_stmt_error($listStmt));
        appdb_stmt_close($listStmt);
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to load listings."]);
    }

    $result = appdb_stmt_get_result($listStmt);
    if (!$result) {
        error_log("Unable to read marketplace listing page: " . appdb_stmt_error($listStmt));
        appdb_stmt_close($listStmt);
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to load listings."]);
    }

    $rawListings = [];
    $listingIds = [];
    $sellerIds = [];
    while ($row = appdb_fetch_assoc($result)) {
        $rawListings[] = $row;
        $listingIds[] = (int) $row["listing_id"];
        $sellerIds[] = (int) $row["seller_user_id"];
    }
    appdb_free_result($result);
    appdb_stmt_close($listStmt);

    $imagesMap = fetchListingImagesMap($conn, $listingIds);
    $ratingsMap = fetchSellerRatingsMap($conn, $sellerIds);
    $activeTxMap = $transactionsEnabled ? fetchActiveTransactionsMap($conn, $listingIds, $viewerId) : [];

    $listings = [];
    foreach ($rawListings as $listing) {
        $lid = (int) $listing["listing_id"];
        $sid = (int) $listing["seller_user_id"];
        $gallery = $imagesMap[$lid] ?? [];
        if ($gallery === []) {
            $gallery = ["images/no-image.jpg"];
        }
        $listing["image"] = $gallery[0];
        $ratingInfo = $ratingsMap[$sid] ?? ["avg" => null, "count" => 0];
        $activeTx = $activeTxMap[$lid] ?? null;

        $txType = $listing["transaction_type"] ?? $listing["transactionType"] ?? $listing["transactiontype"] ?? "Selling";
        $sellerNexconnId = $listing["seller_nexconn_id"] ?? $listing["sellerUserId"] ?? $listing["selleruserid"] ?? null;

        $listing["id"] = "market-" . $lid;
        $listing["listingId"] = $lid;
        $listing["sellerId"] = $sid;
        $listing["sellerUsername"] = (string) ($listing["seller_username"] ?? "");
        $listing["sellerAvatar"] = !empty($listing["seller_avatar"]) ? (string) $listing["seller_avatar"] : "";
        $listing["price"] = (float) $listing["price"];
        $listing["condition"] = (string) $listing["item_condition"];
        $listing["transactionType"] = (string) ($txType ?: "Selling");
        $listing["sellerUserId"] = $sellerNexconnId;
        $listing["images"] = $gallery;
        $listing["sellerRatingAvg"] = $ratingInfo["avg"];
        $listing["sellerRatingCount"] = $ratingInfo["count"];
        $listing["isOwnListing"] = $viewerId > 0 && $sid === $viewerId;
        $listing["canContactSeller"] = $viewerId > 0 &&
            !$listing["isOwnListing"] &&
            is_string($sellerNexconnId) &&
            preg_match('/^[a-f0-9]{32}$/', $sellerNexconnId) === 1;
        $listing["transactionsEnabled"] = $transactionsEnabled;
        $listing["isInProcess"] = $activeTx !== null;
        $listing["activeTransactionStatus"] = $activeTx !== null
            ? ($activeTx["viewerStatus"] ?? $activeTx["primaryStatus"])
            : null;
        $listing["activeTransactionCount"] = $activeTx !== null ? (int) $activeTx["activeCount"] : 0;
        $listing["viewerHasActiveTransaction"] = $activeTx !== null && $activeTx["viewerHasActive"];
        $listing["viewerTransactionQueued"] = $activeTx !== null && $activeTx["viewerIsQueued"];
        $listing["approvalStatus"] = (string) ($listing["approval_status"] ?? "approved");
        $listing["approvalNote"] = isset($listing["approval_note"]) && $listing["approval_note"] !== null && trim((string) $listing["approval_note"]) !== ""
            ? (string) $listing["approval_note"]
            : null;
        $listing["reviewedAt"] = !empty($listing["reviewed_at"])
            ? formatUtcTimestamp((string) $listing["reviewed_at"], "M j, Y · g:i A")
            : null;
        $listing["viewCount"] = (int) ($listing["view_count"] ?? 0);
        unset(
            $listing["listing_id"],
            $listing["seller_user_id"],
            $listing["seller_username"],
            $listing["seller_avatar"],
            $listing["item_condition"],
            $listing["transaction_type"],
            $listing["seller_nexconn_id"],
            $listing["transactiontype"],
            $listing["selleruserid"],
            $listing["approval_status"],
            $listing["approval_note"],
            $listing["reviewed_at"],
            $listing["view_count"]
        );
        $listing["isServerListing"] = true;
        $listings[] = $listing;
    }

    $responsePayload = [
        "success" => true,
        "transactionsEnabled" => $transactionsEnabled,
        "products" => $listings,
        "pagination" => [
            "page" => $page,
            "perPage" => (int) $perPage,
            "total" => $total,
            "totalPages" => $totalPages
        ]
    ];
    if ($mineOnly) {
        $responsePayload["statusCounts"] = fetchSellerApprovalStatusCounts($conn, $viewerId);
    }

    appdb_close($conn);
    productsJsonResponse(200, $responsePayload);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    appdb_close($conn);
    productsJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

if (($_POST["action"] ?? "") === "record_view") {
    $listingId = filter_var($_POST["listing_id"] ?? null, FILTER_VALIDATE_INT);
    if ($listingId === false || $listingId < 1) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "Invalid listing."]);
    }

    $viewerUserId = isAuthenticated() ? (int) $_SESSION["user_id"] : null;
    if ($conn->driver() === "pgsql") {
        $callStmt = appdb_prepare($conn, "CALL sp_record_listing_view(?, ?)");
        if (!$callStmt) {
            appdb_close($conn);
            productsJsonResponse(500, ["success" => false, "message" => "Unable to record listing view."]);
        }
        appdb_stmt_bind_param($callStmt, "ii", $listingId, $viewerUserId);
        if (!appdb_stmt_execute($callStmt)) {
            $dbError = appdb_stmt_error($callStmt);
            appdb_stmt_close($callStmt);
            appdb_close($conn);
            $statusCode = str_contains(strtolower($dbError), "not found") ? 404 : 500;
            productsJsonResponse($statusCode, ["success" => false, "message" => "Unable to record listing view."]);
        }
        appdb_stmt_close($callStmt);

        $countStmt = appdb_prepare($conn, "SELECT view_count FROM marketplace_listings WHERE listing_id = ? LIMIT 1");
        $viewCount = 0;
        if ($countStmt) {
            appdb_stmt_bind_param($countStmt, "i", $listingId);
            if (appdb_stmt_execute($countStmt)) {
                appdb_stmt_bind_result($countStmt, $viewCount);
                appdb_stmt_fetch($countStmt);
            }
            appdb_stmt_close($countStmt);
        }

        appdb_close($conn);
        productsJsonResponse(200, ["success" => true, "viewCount" => (int) $viewCount]);
    }

    appdb_close($conn);
    productsJsonResponse(200, ["success" => true, "viewCount" => 0]);
}

if (!isAuthenticated()) {
    appdb_close($conn);
    productsJsonResponse(401, ["success" => false, "message" => "Sign in to post a listing."]);
}

if (!isValidCsrfToken($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    appdb_close($conn);
    productsJsonResponse(419, ["success" => false, "message" => "Refresh the page and try again."]);
}

$action = (string) ($_POST["action"] ?? "create");
if (!in_array($action, ["create", "update", "delete"], true)) {
    appdb_close($conn);
    productsJsonResponse(422, ["success" => false, "message" => "Invalid listing action."]);
}

if ($action === "delete") {
    $listingId = filter_var($_POST["listing_id"] ?? null, FILTER_VALIDATE_INT);
    if ($listingId === false || $listingId < 1) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "Invalid listing."]);
    }

    $sellerUserId = (int) $_SESSION["user_id"];
    $imageStmt = appdb_prepare(
        $conn,
        "SELECT listing_id
         FROM marketplace_listings
         WHERE listing_id = ? AND seller_user_id = ?
         LIMIT 1"
    );
    if (!$imageStmt) {
        error_log("Unable to prepare marketplace listing removal lookup.");
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to remove the listing."]);
    }
    appdb_stmt_bind_param($imageStmt, "ii", $listingId, $sellerUserId);
    if (!appdb_stmt_execute($imageStmt)) {
        error_log("Unable to look up marketplace listing for removal: " . appdb_stmt_error($imageStmt));
        appdb_stmt_close($imageStmt);
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to remove the listing."]);
    }

    $foundListingId = 0;
    appdb_stmt_bind_result($imageStmt, $foundListingId);
    $listingFound = appdb_stmt_fetch($imageStmt);
    appdb_stmt_close($imageStmt);
    if (!$listingFound) {
        appdb_close($conn);
        productsJsonResponse(404, ["success" => false, "message" => "Listing not found."]);
    }

    $galleryMap = fetchListingImagesMap($conn, [$listingId]);
    $allImagesToDelete = array_unique($galleryMap[$listingId] ?? []);

    $deleteStmt = appdb_prepare(
        $conn,
        "DELETE FROM marketplace_listings
         WHERE listing_id = ? AND seller_user_id = ?"
    );
    if (!$deleteStmt) {
        error_log("Unable to prepare marketplace listing removal.");
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to remove the listing."]);
    }
    appdb_stmt_bind_param($deleteStmt, "ii", $listingId, $sellerUserId);
    if (!appdb_stmt_execute($deleteStmt)) {
        error_log("Unable to remove marketplace listing: " . appdb_stmt_error($deleteStmt));
        appdb_stmt_close($deleteStmt);
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to remove the listing."]);
    }
    if (appdb_stmt_affected_rows($deleteStmt) !== 1) {
        appdb_stmt_close($deleteStmt);
        appdb_close($conn);
        productsJsonResponse(404, ["success" => false, "message" => "Listing not found."]);
    }

    appdb_stmt_close($deleteStmt);
    appdb_close($conn);
    foreach ($allImagesToDelete as $path) {
        removeUploadedProductImage($path);
    }
    productsJsonResponse(200, ["success" => true, "listingId" => (int) $listingId]);
}

$name = trim((string) ($_POST["name"] ?? ""));
$category = trim((string) ($_POST["category"] ?? ""));
$condition = trim((string) ($_POST["condition"] ?? ""));
$transactionType = trim((string) ($_POST["transaction_type"] ?? "Selling"));
$description = trim((string) ($_POST["description"] ?? ""));
$priceInput = trim((string) ($_POST["price"] ?? ""));

$allowedCategories = ["Books", "Uniforms", "Electronics", "School Supplies", "Others"];
$allowedConditions = ["New", "Like New", "Good", "Fair"];
$allowedTransactionTypes = ["Selling", "Trading", "Renting", "Borrowing"];

if (!in_array($transactionType, $allowedTransactionTypes, true)) {
    appdb_close($conn);
    productsJsonResponse(422, ["success" => false, "message" => "Choose a valid transaction option."]);
}

// Trading and Borrowing allow 0.00 (optional price)
if ($priceInput === "" && in_array($transactionType, ["Trading", "Borrowing"], true)) {
    $priceInput = "0";
}

$validPriceFormat = preg_match('/^\d+(?:\.\d{1,2})?$/D', $priceInput) === 1;
$numericPrice = is_numeric($priceInput) ? (float) $priceInput : -1.0;
$priceRequiredPositive = in_array($transactionType, ["Selling", "Renting"], true);

if (
    $name === "" ||
    strlen($name) > 120 ||
    preg_match('//u', $name) !== 1 ||
    !in_array($category, $allowedCategories, true) ||
    !in_array($condition, $allowedConditions, true) ||
    $description === "" ||
    strlen($description) > 5000 ||
    preg_match('//u', $description) !== 1 ||
    !$validPriceFormat ||
    ($priceRequiredPositive && $numericPrice <= 0) ||
    (!$priceRequiredPositive && $numericPrice < 0) ||
    $numericPrice > 99999999.99
) {
    appdb_close($conn);
    productsJsonResponse(422, ["success" => false, "message" => "Check the listing details and try again."]);
}

$imageExtensions = [
    "image/jpeg" => "jpg",
    "image/png" => "png",
    "image/webp" => "webp"
];

$listingId = null;
$currentImagePath = "";
$previousGalleryPaths = [];
$existingApprovalStatus = "approved";
$resubmittedForApproval = false;
if ($action === "update") {
    $listingId = filter_var($_POST["listing_id"] ?? null, FILTER_VALIDATE_INT);
    if ($listingId === false || $listingId < 1) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "Invalid listing."]);
    }

    $sellerUserId = (int) $_SESSION["user_id"];
    $existingStmt = appdb_prepare(
        $conn,
        "SELECT listing_id, approval_status
         FROM marketplace_listings
         WHERE listing_id = ? AND seller_user_id = ?
         LIMIT 1"
    );
    if (!$existingStmt) {
        error_log("Unable to prepare marketplace listing update lookup.");
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to update the listing."]);
    }
    appdb_stmt_bind_param($existingStmt, "ii", $listingId, $sellerUserId);
    if (!appdb_stmt_execute($existingStmt)) {
        error_log("Unable to look up marketplace listing for update: " . appdb_stmt_error($existingStmt));
        appdb_stmt_close($existingStmt);
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to update the listing."]);
    }
    $foundId = 0;
    $foundApprovalStatus = "approved";
    appdb_stmt_bind_result($existingStmt, $foundId, $foundApprovalStatus);
    $listingFound = appdb_stmt_fetch($existingStmt);
    appdb_stmt_close($existingStmt);
    if (!$listingFound) {
        appdb_close($conn);
        productsJsonResponse(404, ["success" => false, "message" => "Listing not found."]);
    }
    $existingApprovalStatus = (string) ($foundApprovalStatus ?: "approved");
    $resubmittedForApproval = $existingApprovalStatus === "rejected";
    $galleryMap = fetchListingImagesMap($conn, [$listingId]);
    $previousGalleryPaths = array_values(array_unique($galleryMap[$listingId] ?? []));
    $currentImagePath = $previousGalleryPaths[0] ?? "images/no-image.jpg";
}

$sellerUserId = (int) $_SESSION["user_id"];
$sellerNexconnId = $action === "create" ? nexconnUserId($conn, $sellerUserId) : null;
if ($action === "create" && $sellerNexconnId === null) {
    appdb_close($conn);
    productsJsonResponse(500, ["success" => false, "message" => "Unable to link this listing to your account."]);
}

$uploadedFiles = collectUploadedProductImages();
$hasImages = $uploadedFiles !== [];
$photoManifestRaw = $action === "update" ? trim((string) ($_POST["photo_manifest"] ?? "")) : "";
$usePhotoManifest = $action === "update" && $photoManifestRaw !== "";
$parsedManifest = [];

if ($usePhotoManifest) {
    $decodedManifest = json_decode($photoManifestRaw, true);
    if (!is_array($decodedManifest)) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "Invalid photo list submitted."]);
    }
    if (count($decodedManifest) < 1) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "Please keep or upload at least 1 product photo."]);
    }
    if (count($decodedManifest) > 5) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "You can have up to 5 photos per listing."]);
    }

    $seenExisting = [];
    $seenNewIndexes = [];
    foreach ($decodedManifest as $entry) {
        if (!is_array($entry)) {
            appdb_close($conn);
            productsJsonResponse(422, ["success" => false, "message" => "Invalid photo list entry."]);
        }
        $type = (string) ($entry["type"] ?? "");
        if ($type === "existing") {
            $path = (string) ($entry["path"] ?? "");
            if ($path === "" || !in_array($path, $previousGalleryPaths, true) || isset($seenExisting[$path])) {
                appdb_close($conn);
                productsJsonResponse(422, ["success" => false, "message" => "One of the selected existing photos is no longer valid."]);
            }
            $seenExisting[$path] = true;
            $parsedManifest[] = ["type" => "existing", "path" => $path];
        } elseif ($type === "new") {
            $idx = filter_var($entry["index"] ?? null, FILTER_VALIDATE_INT);
            if ($idx === false || $idx < 0 || !isset($uploadedFiles[$idx]) || isset($seenNewIndexes[$idx])) {
                appdb_close($conn);
                productsJsonResponse(422, ["success" => false, "message" => "One of the uploaded photos could not be matched."]);
            }
            $seenNewIndexes[$idx] = true;
            $parsedManifest[] = ["type" => "new", "index" => (int) $idx];
        } else {
            appdb_close($conn);
            productsJsonResponse(422, ["success" => false, "message" => "Invalid photo list entry."]);
        }
    }

    if (count($seenNewIndexes) !== count($uploadedFiles)) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "Uploaded photos did not match the photo selection."]);
    }
} else {
    if ($action === "create" && !$hasImages) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "Please upload at least 1 product photo."]);
    }
    if (count($uploadedFiles) > 5) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "You can upload up to 5 photos per listing."]);
    }
}

$uploadedUrls = [];
if ($hasImages) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($uploadedFiles as $fileIdx => $file) {
        if (
            $file["error"] !== UPLOAD_ERR_OK ||
            !is_uploaded_file($file["tmp_name"]) ||
            $file["size"] < 1 ||
            $file["size"] > 2 * 1024 * 1024
        ) {
            cleanupUploadedProductUrls($uploadedUrls);
            appdb_close($conn);
            productsJsonResponse(422, ["success" => false, "message" => "Each image must be smaller than 2MB."]);
        }

        $mimeType = $finfo->file($file["tmp_name"]);
        if (!isset($imageExtensions[$mimeType])) {
            cleanupUploadedProductUrls($uploadedUrls);
            appdb_close($conn);
            productsJsonResponse(422, ["success" => false, "message" => "Use JPG, PNG, or WEBP images only."]);
        }

        $saved = storageUploadImage(
            $file["tmp_name"],
            $mimeType,
            $imageExtensions[$mimeType],
            "products",
            bin2hex(random_bytes(16)),
            1200
        );
        if ($saved === null) {
            cleanupUploadedProductUrls($uploadedUrls);
            appdb_close($conn);
            $storageErr = storageLastError();
            error_log("Unable to save an uploaded marketplace product image: " . $storageErr);
            productsJsonResponse(500, [
                "success" => false,
                "message" => $storageErr !== ""
                    ? "Unable to save the product images. " . $storageErr
                    : "Unable to save the product images."
            ]);
        }
        $uploadedUrls[$fileIdx] = $saved["url"];
    }
}

$shouldReplaceGallery = $usePhotoManifest || $hasImages;
$finalGalleryPaths = [];
if ($usePhotoManifest) {
    foreach ($parsedManifest as $entry) {
        if ($entry["type"] === "existing") {
            $finalGalleryPaths[] = $entry["path"];
        } else {
            $finalGalleryPaths[] = $uploadedUrls[$entry["index"]];
        }
    }
} elseif ($hasImages) {
    $finalGalleryPaths = array_values($uploadedUrls);
}

$imageUrl = $finalGalleryPaths !== [] ? $finalGalleryPaths[0] : $currentImagePath;
$price = round($numericPrice, 2);

if (!appdb_begin_transaction($conn)) {
    cleanupUploadedProductUrls($uploadedUrls);
    error_log("Unable to begin marketplace listing save transaction.");
    appdb_close($conn);
    productsJsonResponse(500, ["success" => false, "message" => "Unable to save the listing."]);
}

$categoryId = resolveListingLookupId($conn, "listing_categories", "category_id", $category);
$conditionId = resolveListingLookupId($conn, "listing_conditions", "condition_id", $condition);
$transactionTypeId = resolveListingLookupId($conn, "transaction_types", "transaction_type_id", $transactionType);
if ($categoryId === null || $conditionId === null || $transactionTypeId === null) {
    appdb_rollback($conn);
    cleanupUploadedProductUrls($uploadedUrls);
    appdb_close($conn);
    productsJsonResponse(422, ["success" => false, "message" => "Invalid category, condition, or transaction option."]);
}

$resultingApprovalStatus = $action === "create"
    ? "pending"
    : ($resubmittedForApproval ? "pending" : $existingApprovalStatus);

if ($action === "update") {
    if ($resubmittedForApproval) {
        $stmt = appdb_prepare(
            $conn,
            "UPDATE marketplace_listings
             SET name = ?, price = ?, transaction_type_id = ?, category_id = ?, condition_id = ?, description = ?,
                 approval_status = 'pending', approval_note = NULL, reviewed_by_user_id = NULL, reviewed_at = NULL
             WHERE listing_id = ? AND seller_user_id = ?"
        );
    } else {
        $stmt = appdb_prepare(
            $conn,
            "UPDATE marketplace_listings
             SET name = ?, price = ?, transaction_type_id = ?, category_id = ?, condition_id = ?, description = ?
             WHERE listing_id = ? AND seller_user_id = ?"
        );
    }
} else {
    $stmt = appdb_prepare(
        $conn,
        "INSERT INTO marketplace_listings
            (seller_user_id, name, price, transaction_type_id, category_id, condition_id, description, approval_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')"
    );
}

if (!$stmt) {
    appdb_rollback($conn);
    cleanupUploadedProductUrls($uploadedUrls);
    appdb_close($conn);
    error_log("Unable to prepare marketplace listing save.");
    productsJsonResponse(500, ["success" => false, "message" => "Unable to save the listing."]);
}

if ($action === "update") {
    appdb_stmt_bind_param(
        $stmt,
        "sdiiisii",
        $name,
        $price,
        $transactionTypeId,
        $categoryId,
        $conditionId,
        $description,
        $listingId,
        $sellerUserId
    );
} else {
    appdb_stmt_bind_param(
        $stmt,
        "isdiiis",
        $sellerUserId,
        $name,
        $price,
        $transactionTypeId,
        $categoryId,
        $conditionId,
        $description
    );
}

if (!appdb_stmt_execute($stmt)) {
    error_log("Unable to save marketplace listing: " . appdb_stmt_error($stmt));
    appdb_stmt_close($stmt);
    appdb_rollback($conn);
    cleanupUploadedProductUrls($uploadedUrls);
    appdb_close($conn);
    productsJsonResponse(500, ["success" => false, "message" => "Unable to save the listing."]);
}

if ($action === "create") {
    $listingId = (int) appdb_insert_id($conn);
}
appdb_stmt_close($stmt);

if ($shouldReplaceGallery && $listingId > 0) {
    if ($action === "update") {
        $clearStmt = appdb_prepare($conn, "DELETE FROM marketplace_listing_images WHERE listing_id = ?");
        if (!$clearStmt) {
            appdb_rollback($conn);
            cleanupUploadedProductUrls($uploadedUrls);
            error_log("Unable to prepare marketplace listing image replacement.");
            appdb_close($conn);
            productsJsonResponse(500, ["success" => false, "message" => "Unable to save the product images."]);
        }
        appdb_stmt_bind_param($clearStmt, "i", $listingId);
        if (!appdb_stmt_execute($clearStmt)) {
            error_log("Unable to replace marketplace listing images: " . appdb_stmt_error($clearStmt));
            appdb_stmt_close($clearStmt);
            appdb_rollback($conn);
            cleanupUploadedProductUrls($uploadedUrls);
            appdb_close($conn);
            productsJsonResponse(500, ["success" => false, "message" => "Unable to save the product images."]);
        }
        appdb_stmt_close($clearStmt);
    }

    $imgStmt = appdb_prepare(
        $conn,
        "INSERT INTO marketplace_listing_images (listing_id, image_path, sort_order) VALUES (?, ?, ?)"
    );
    if (!$imgStmt) {
        appdb_rollback($conn);
        cleanupUploadedProductUrls($uploadedUrls);
        error_log("Unable to prepare marketplace listing image records.");
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to save the product images."]);
    }
    $imagesSaved = true;
    foreach ($finalGalleryPaths as $order => $url) {
        appdb_stmt_bind_param($imgStmt, "isi", $listingId, $url, $order);
        if (!appdb_stmt_execute($imgStmt)) {
            error_log("Unable to save a marketplace listing image: " . appdb_stmt_error($imgStmt));
            $imagesSaved = false;
            break;
        }
    }
    appdb_stmt_close($imgStmt);
    if (!$imagesSaved) {
        appdb_rollback($conn);
        cleanupUploadedProductUrls($uploadedUrls);
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to save the product images."]);
    }
}

if (!appdb_commit($conn)) {
    appdb_rollback($conn);
    cleanupUploadedProductUrls($uploadedUrls);
    error_log("Unable to commit marketplace listing changes.");
    appdb_close($conn);
    productsJsonResponse(500, ["success" => false, "message" => "Unable to save the listing."]);
}

$ratingsMap = fetchSellerRatingsMap($conn, [$sellerUserId]);
$ratingInfo = $ratingsMap[$sellerUserId] ?? ["avg" => null, "count" => 0];
appdb_close($conn);

if ($action === "update") {
    if ($shouldReplaceGallery) {
        $removedOldPaths = array_diff($previousGalleryPaths, $finalGalleryPaths);
        foreach ($removedOldPaths as $oldPath) {
            removeUploadedProductImage($oldPath);
        }
    }
    $updateMessage = $resubmittedForApproval
        ? "Listing updated and resubmitted for admin approval."
        : ($resultingApprovalStatus === "pending"
            ? "Listing updated. It is still pending admin approval."
            : "Listing updated.");
    productsJsonResponse(200, [
        "success" => true,
        "listingId" => (int) $listingId,
        "approvalStatus" => $resultingApprovalStatus,
        "resubmitted" => $resubmittedForApproval,
        "message" => $updateMessage
    ]);
}

productsJsonResponse(201, [
    "success" => true,
    "message" => "Your listing has been submitted and is pending admin approval before appearing in the marketplace.",
    "product" => [
        "id" => "market-" . $listingId,
        "listingId" => $listingId,
        "sellerId" => $sellerUserId,
        "name" => $name,
        "price" => $price,
        "transactionType" => $transactionType,
        "category" => $category,
        "condition" => $condition,
        "description" => $description,
        "image" => $imageUrl,
        "images" => $finalGalleryPaths,
        "seller" => $_SESSION["full_name"] ?? "IskoFinds Student",
        "sellerUserId" => $sellerNexconnId,
        "sellerRatingAvg" => $ratingInfo["avg"],
        "sellerRatingCount" => $ratingInfo["count"],
        "approvalStatus" => "pending",
        "approvalNote" => null,
        "reviewedAt" => null,
        "isInProcess" => false,
        "activeTransactionStatus" => null,
        "viewerHasActiveTransaction" => false,
        "isOwnListing" => true,
        "canContactSeller" => false,
        "isServerListing" => true
    ]
]);
