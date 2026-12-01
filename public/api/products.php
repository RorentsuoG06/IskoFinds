<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/NexconnService.php";
require_once __DIR__ . "/../../src/Services/MarketplaceSchema.php";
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
    $stmt = appdb_prepare(
        $conn,
        "SELECT seller_user_id, AVG(rating) AS avg_rating, COUNT(*) AS rating_count
         FROM marketplace_seller_ratings
         WHERE seller_user_id IN ($placeholders)
         GROUP BY seller_user_id"
    );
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
    $sort = (string) ($_GET["sort"] ?? "default");
    $page = filter_var($_GET["page"] ?? 1, FILTER_VALIDATE_INT);
    $perPage = filter_var($_GET["per_page"] ?? 12, FILTER_VALIDATE_INT);
    $categories = ["Books", "Uniforms", "Electronics", "School Supplies", "Others"];
    $transactionTypes = ["Selling", "Trading", "Renting", "Borrowing"];
    $sortOptions = [
        "default" => "l.created_at DESC, l.listing_id DESC",
        "low" => "l.price ASC, l.listing_id DESC",
        "high" => "l.price DESC, l.listing_id DESC",
        "name" => "l.name ASC, l.listing_id DESC"
    ];

    if (
        strlen($search) > 480 ||
        preg_match('//u', $search) !== 1 ||
        ($category !== "" && $category !== "all" && !in_array($category, $categories, true)) ||
        ($transactionType !== "" && $transactionType !== "all" && !in_array($transactionType, $transactionTypes, true)) ||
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
    if (!$mineOnly && $transactionsEnabled) {
        $filters[] = "NOT EXISTS (
            SELECT 1
            FROM marketplace_transactions AS transaction_record
            WHERE transaction_record.listing_id = l.listing_id
              AND (
                  transaction_record.status IN ('pending', 'accepted')
                  OR (
                      transaction_record.status = 'completed'
                      AND transaction_record.transaction_type IN ('Selling', 'Trading')
                  )
              )
        )";
    }
    if ($mineOnly) {
        $filters[] = "l.seller_user_id = ?";
        $filterParams[] = $viewerId;
        $filterTypes .= "i";
    }
    if ($category !== "" && $category !== "all") {
        $filters[] = "c.name = ?";
        $filterParams[] = $category;
        $filterTypes .= "s";
    }
    if ($transactionType !== "" && $transactionType !== "all") {
        $filters[] = "tt.name = ?";
        $filterParams[] = $transactionType;
        $filterTypes .= "s";
    }
    if ($search !== "") {
        $filters[] = "(LOWER(l.name) LIKE LOWER(?) OR LOWER(l.description) LIKE LOWER(?) OR LOWER(u.full_name) LIKE LOWER(?))";
        $like = "%" . $search . "%";
        array_push($filterParams, $like, $like, $like);
        $filterTypes .= "sss";
    }

    $whereSql = $filters === [] ? "" : " WHERE " . implode(" AND ", $filters);
    $fromSql = " FROM marketplace_listings l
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
    $query = "SELECT l.listing_id, l.seller_user_id, l.name, l.price,
                     tt.name AS transaction_type, c.name AS category,
                     cond.name AS item_condition, l.description,
                     u.full_name AS seller,
                     u.nexconn_user_id AS seller_nexconn_id"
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

        $txType = $listing["transaction_type"] ?? $listing["transactionType"] ?? $listing["transactiontype"] ?? "Selling";
        $sellerNexconnId = $listing["seller_nexconn_id"] ?? $listing["sellerUserId"] ?? $listing["selleruserid"] ?? null;

        $listing["id"] = "market-" . $lid;
        $listing["listingId"] = $lid;
        $listing["sellerId"] = $sid;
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
        unset(
            $listing["listing_id"],
            $listing["seller_user_id"],
            $listing["item_condition"],
            $listing["transaction_type"],
            $listing["seller_nexconn_id"],
            $listing["transactiontype"],
            $listing["selleruserid"]
        );
        $listing["isServerListing"] = true;
        $listings[] = $listing;
    }

    appdb_close($conn);
    productsJsonResponse(200, [
        "success" => true,
        "transactionsEnabled" => $transactionsEnabled,
        "products" => $listings,
        "pagination" => [
            "page" => $page,
            "perPage" => (int) $perPage,
            "total" => $total,
            "totalPages" => $totalPages
        ]
    ]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    appdb_close($conn);
    productsJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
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
if ($action === "update") {
    $listingId = filter_var($_POST["listing_id"] ?? null, FILTER_VALIDATE_INT);
    if ($listingId === false || $listingId < 1) {
        appdb_close($conn);
        productsJsonResponse(422, ["success" => false, "message" => "Invalid listing."]);
    }

    $sellerUserId = (int) $_SESSION["user_id"];
    $existingStmt = appdb_prepare(
        $conn,
        "SELECT listing_id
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
    appdb_stmt_bind_result($existingStmt, $foundId);
    $listingFound = appdb_stmt_fetch($existingStmt);
    appdb_stmt_close($existingStmt);
    if (!$listingFound) {
        appdb_close($conn);
        productsJsonResponse(404, ["success" => false, "message" => "Listing not found."]);
    }
    $galleryMap = fetchListingImagesMap($conn, [$listingId]);
    $previousGalleryPaths = array_unique($galleryMap[$listingId] ?? []);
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
if ($action === "create" && !$hasImages) {
    appdb_close($conn);
    productsJsonResponse(422, ["success" => false, "message" => "Please upload at least 1 product photo."]);
}
if (count($uploadedFiles) > 5) {
    appdb_close($conn);
    productsJsonResponse(422, ["success" => false, "message" => "You can upload up to 5 photos per listing."]);
}

$uploadedDiskPaths = [];
$uploadedUrls = [];
if ($hasImages) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($uploadedFiles as $file) {
        if (
            $file["error"] !== UPLOAD_ERR_OK ||
            !is_uploaded_file($file["tmp_name"]) ||
            $file["size"] < 1 ||
            $file["size"] > 2 * 1024 * 1024
        ) {
            foreach ($uploadedUrls as $prevUrl) {
                storageDeleteImage($prevUrl);
            }
            appdb_close($conn);
            productsJsonResponse(422, ["success" => false, "message" => "Each image must be smaller than 2MB."]);
        }

        $mimeType = $finfo->file($file["tmp_name"]);
        if (!isset($imageExtensions[$mimeType])) {
            foreach ($uploadedUrls as $prevUrl) {
                storageDeleteImage($prevUrl);
            }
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
            foreach ($uploadedUrls as $prevUrl) {
                storageDeleteImage($prevUrl);
            }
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
        if ($saved["diskPath"] !== null) {
            $uploadedDiskPaths[] = $saved["diskPath"];
        }
        $uploadedUrls[] = $saved["url"];
    }
}

$imageUrl = $hasImages ? $uploadedUrls[0] : $currentImagePath;
$price = round($numericPrice, 2);

if (!appdb_begin_transaction($conn)) {
    foreach ($uploadedDiskPaths as $diskPath) {
        if (is_file($diskPath)) {
            unlink($diskPath);
        }
    }
    error_log("Unable to begin marketplace listing save transaction.");
    appdb_close($conn);
    productsJsonResponse(500, ["success" => false, "message" => "Unable to save the listing."]);
}

$categoryId = resolveListingLookupId($conn, "listing_categories", "category_id", $category);
$conditionId = resolveListingLookupId($conn, "listing_conditions", "condition_id", $condition);
$transactionTypeId = resolveListingLookupId($conn, "transaction_types", "transaction_type_id", $transactionType);
if ($categoryId === null || $conditionId === null || $transactionTypeId === null) {
    appdb_rollback($conn);
    foreach ($uploadedUrls as $prevUrl) {
        storageDeleteImage($prevUrl);
    }
    appdb_close($conn);
    productsJsonResponse(422, ["success" => false, "message" => "Invalid category, condition, or transaction option."]);
}

if ($action === "update") {
    $stmt = appdb_prepare(
        $conn,
        "UPDATE marketplace_listings
         SET name = ?, price = ?, transaction_type_id = ?, category_id = ?, condition_id = ?, description = ?
         WHERE listing_id = ? AND seller_user_id = ?"
    );
} else {
    $stmt = appdb_prepare(
        $conn,
        "INSERT INTO marketplace_listings
            (seller_user_id, name, price, transaction_type_id, category_id, condition_id, description)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
}

if (!$stmt) {
    appdb_rollback($conn);
    foreach ($uploadedUrls as $prevUrl) {
        storageDeleteImage($prevUrl);
    }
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
    foreach ($uploadedDiskPaths as $diskPath) {
        if (is_file($diskPath)) {
            unlink($diskPath);
        }
    }
    appdb_close($conn);
    productsJsonResponse(500, ["success" => false, "message" => "Unable to save the listing."]);
}

if ($action === "create") {
    $listingId = (int) appdb_insert_id($conn);
}
appdb_stmt_close($stmt);

if ($hasImages && $listingId > 0) {
    if ($action === "update") {
        $clearStmt = appdb_prepare($conn, "DELETE FROM marketplace_listing_images WHERE listing_id = ?");
        if (!$clearStmt) {
            appdb_rollback($conn);
            foreach ($uploadedDiskPaths as $diskPath) {
                if (is_file($diskPath)) {
                    unlink($diskPath);
                }
            }
            error_log("Unable to prepare marketplace listing image replacement.");
            appdb_close($conn);
            productsJsonResponse(500, ["success" => false, "message" => "Unable to save the product images."]);
        }
        appdb_stmt_bind_param($clearStmt, "i", $listingId);
        if (!appdb_stmt_execute($clearStmt)) {
            error_log("Unable to replace marketplace listing images: " . appdb_stmt_error($clearStmt));
            appdb_stmt_close($clearStmt);
            appdb_rollback($conn);
            foreach ($uploadedDiskPaths as $diskPath) {
                if (is_file($diskPath)) {
                    unlink($diskPath);
                }
            }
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
        foreach ($uploadedDiskPaths as $diskPath) {
            if (is_file($diskPath)) {
                unlink($diskPath);
            }
        }
        error_log("Unable to prepare marketplace listing image records.");
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to save the product images."]);
    }
    $imagesSaved = true;
    foreach ($uploadedUrls as $order => $url) {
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
        foreach ($uploadedDiskPaths as $diskPath) {
            if (is_file($diskPath)) {
                unlink($diskPath);
            }
        }
        appdb_close($conn);
        productsJsonResponse(500, ["success" => false, "message" => "Unable to save the product images."]);
    }
}

if (!appdb_commit($conn)) {
    appdb_rollback($conn);
    foreach ($uploadedDiskPaths as $diskPath) {
        if (is_file($diskPath)) {
            unlink($diskPath);
        }
    }
    error_log("Unable to commit marketplace listing changes.");
    appdb_close($conn);
    productsJsonResponse(500, ["success" => false, "message" => "Unable to save the listing."]);
}

$ratingsMap = fetchSellerRatingsMap($conn, [$sellerUserId]);
$ratingInfo = $ratingsMap[$sellerUserId] ?? ["avg" => null, "count" => 0];
appdb_close($conn);

if ($action === "update") {
    if ($hasImages) {
        foreach ($previousGalleryPaths as $oldPath) {
            removeUploadedProductImage($oldPath);
        }
    }
    productsJsonResponse(200, [
        "success" => true,
        "listingId" => (int) $listingId
    ]);
}

productsJsonResponse(201, [
    "success" => true,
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
        "images" => $uploadedUrls,
        "seller" => $_SESSION["full_name"] ?? "IskoFinds Student",
        "sellerUserId" => $sellerNexconnId,
        "sellerRatingAvg" => $ratingInfo["avg"],
        "sellerRatingCount" => $ratingInfo["count"],
        "isOwnListing" => true,
        "canContactSeller" => false,
        "isServerListing" => true
    ]
]);
