<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/StorageService.php";

header("Content-Type: application/json; charset=UTF-8");

function forumHandleOptionalImageUpload(): array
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
        "forum_" . bin2hex(random_bytes(12)),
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

function forumJsonResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function forumBindParams(AppDatabaseStatement $statement, string $types, array &$params): bool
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

function forumResolveLookupId(AppDatabaseConnection $conn, string $table, string $idCol, string $name): ?int
{
    $allowed = [
        "listing_categories" => "category_id",
        "transaction_types" => "transaction_type_id",
    ];
    if (!isset($allowed[$table]) || $allowed[$table] !== $idCol) {
        return null;
    }

    $stmt = appdb_prepare($conn, "SELECT {$idCol} FROM {$table} WHERE name = ? LIMIT 1");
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

ensureSessionStarted();
restoreRememberedSession();

$viewerId = isset($_SESSION["user_id"]) ? (int) $_SESSION["user_id"] : 0;
$viewerIsAdmin = $viewerId > 0 && isAdmin();

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $action = (string) ($_GET["action"] ?? "list");

    if ($action === "my_listings") {
        if ($viewerId < 1) {
            appdb_close($conn);
            forumJsonResponse(401, ["success" => false, "message" => "Sign in to attach a listing."]);
        }

        $stmt = appdb_prepare(
            $conn,
            "SELECT l.listing_id, l.name, l.price, tt.name AS transaction_type,
                    cond.name AS item_condition,
                    COALESCE(
                        (SELECT i.image_path
                         FROM marketplace_listing_images i
                         WHERE i.listing_id = l.listing_id
                         ORDER BY i.sort_order ASC, i.image_id ASC
                         LIMIT 1),
                        'images/no-image.jpg'
                    ) AS image_path
             FROM marketplace_listings l
             INNER JOIN transaction_types tt ON tt.transaction_type_id = l.transaction_type_id
             INNER JOIN listing_conditions cond ON cond.condition_id = l.condition_id
             WHERE l.seller_user_id = ?
             ORDER BY l.created_at DESC, l.listing_id DESC
             LIMIT 50"
        );
        if (!$stmt) {
            appdb_close($conn);
            forumJsonResponse(500, ["success" => false, "message" => "Unable to load your listings."]);
        }
        appdb_stmt_bind_param($stmt, "i", $viewerId);
        if (!appdb_stmt_execute($stmt)) {
            appdb_stmt_close($stmt);
            appdb_close($conn);
            forumJsonResponse(500, ["success" => false, "message" => "Unable to load your listings."]);
        }
        $res = appdb_stmt_get_result($stmt);
        $items = [];
        if ($res) {
            while ($row = appdb_fetch_assoc($res)) {
                $items[] = [
                    "listingId" => (int) $row["listing_id"],
                    "name" => (string) $row["name"],
                    "price" => (float) $row["price"],
                    "transactionType" => (string) $row["transaction_type"],
                    "condition" => (string) $row["item_condition"],
                    "image" => (string) ($row["image_path"] ?: "images/no-image.jpg"),
                ];
            }
            appdb_free_result($res);
        }
        appdb_stmt_close($stmt);
        appdb_close($conn);
        forumJsonResponse(200, ["success" => true, "listings" => $items]);
    }

    if ($action === "comments") {
        $postId = filter_var($_GET["post_id"] ?? null, FILTER_VALIDATE_INT);
        if ($postId === false || $postId < 1) {
            appdb_close($conn);
            forumJsonResponse(422, ["success" => false, "message" => "Invalid forum post."]);
        }

        $stmt = appdb_prepare(
            $conn,
            "SELECT fc.comment_id, fc.post_id, fc.author_user_id, fc.attached_listing_id,
                    fc.offer_price, fc.comment_text, fc.image_path, fc.created_at,
                    u.full_name AS author_name, u.username AS author_username, u.avatar_path AS author_avatar,
                    l.name AS listing_name, l.price AS listing_price, l.seller_user_id AS listing_seller_id,
                    tt.name AS listing_tx_type, cond.name AS listing_condition, c.name AS listing_category,
                    COALESCE(
                        (SELECT i.image_path
                         FROM marketplace_listing_images i
                         WHERE i.listing_id = l.listing_id
                         ORDER BY i.sort_order ASC, i.image_id ASC
                         LIMIT 1),
                        'images/no-image.jpg'
                    ) AS listing_image
             FROM forum_comments fc
             INNER JOIN users u ON u.user_id = fc.author_user_id
             LEFT JOIN marketplace_listings l ON l.listing_id = fc.attached_listing_id
             LEFT JOIN transaction_types tt ON tt.transaction_type_id = l.transaction_type_id
             LEFT JOIN listing_conditions cond ON cond.condition_id = l.condition_id
             LEFT JOIN listing_categories c ON c.category_id = l.category_id
             WHERE fc.post_id = ?
             ORDER BY fc.created_at ASC, fc.comment_id ASC
             LIMIT 100"
        );
        if (!$stmt) {
            appdb_close($conn);
            forumJsonResponse(500, ["success" => false, "message" => "Unable to load comments."]);
        }
        appdb_stmt_bind_param($stmt, "i", $postId);
        if (!appdb_stmt_execute($stmt)) {
            appdb_stmt_close($stmt);
            appdb_close($conn);
            forumJsonResponse(500, ["success" => false, "message" => "Unable to load comments."]);
        }

        $res = appdb_stmt_get_result($stmt);
        $comments = [];
        if ($res) {
            while ($row = appdb_fetch_assoc($res)) {
                $attached = null;
                if ($row["attached_listing_id"] !== null && $row["listing_name"] !== null) {
                    $listingSellerId = (int) $row["listing_seller_id"];
                    $attached = [
                        "listingId" => (int) $row["attached_listing_id"],
                        "name" => (string) $row["listing_name"],
                        "price" => (float) $row["listing_price"],
                        "transactionType" => (string) ($row["listing_tx_type"] ?? "Selling"),
                        "condition" => (string) ($row["listing_condition"] ?? ""),
                        "category" => (string) ($row["listing_category"] ?? ""),
                        "image" => (string) ($row["listing_image"] ?: "images/no-image.jpg"),
                        "isOwnListing" => $viewerId > 0 && $listingSellerId === $viewerId,
                    ];
                }
                $authorId = (int) $row["author_user_id"];
                $comments[] = [
                    "commentId" => (int) $row["comment_id"],
                    "postId" => (int) $row["post_id"],
                    "authorName" => (string) $row["author_name"],
                    "authorUsername" => (string) $row["author_username"],
                    "authorAvatar" => $row["author_avatar"] ? (string) $row["author_avatar"] : null,
                    "offerPrice" => $row["offer_price"] !== null ? (float) $row["offer_price"] : null,
                    "commentText" => (string) $row["comment_text"],
                    "imagePath" => $row["image_path"] ? (string) $row["image_path"] : null,
                    "createdAt" => date("M j, Y · g:i A", strtotime((string) $row["created_at"])),
                    "canDelete" => $viewerId > 0 && ($viewerId === $authorId || $viewerIsAdmin),
                    "attachedListing" => $attached,
                ];
            }
            appdb_free_result($res);
        }
        appdb_stmt_close($stmt);
        appdb_close($conn);
        forumJsonResponse(200, ["success" => true, "comments" => $comments]);
    }

    // Default GET action: list forum posts
    $status = (string) ($_GET["status"] ?? "open");
    $category = trim((string) ($_GET["category"] ?? "all"));
    $search = trim((string) ($_GET["search"] ?? ""));
    $mineOnly = ((string) ($_GET["mine"] ?? "")) === "1";
    $page = filter_var($_GET["page"] ?? 1, FILTER_VALIDATE_INT);
    $perPage = 10;

    $allowedStatuses = ["open", "fulfilled", "closed", "all"];
    $allowedCategories = ["Books", "Uniforms", "Electronics", "School Supplies", "Others"];
    if (
        !in_array($status, $allowedStatuses, true) ||
        ($category !== "" && $category !== "all" && !in_array($category, $allowedCategories, true)) ||
        $page === false ||
        $page < 1 ||
        strlen($search) > 300
    ) {
        appdb_close($conn);
        forumJsonResponse(422, ["success" => false, "message" => "Invalid forum filter."]);
    }
    if ($mineOnly && $viewerId < 1) {
        appdb_close($conn);
        forumJsonResponse(401, ["success" => false, "message" => "Sign in to view your forum posts."]);
    }

    $filters = [];
    $params = [];
    $types = "";
    if ($status !== "all") {
        $filters[] = "fp.status = ?";
        $params[] = $status;
        $types .= "s";
    }
    if ($category !== "" && $category !== "all") {
        $filters[] = "c.name = ?";
        $params[] = $category;
        $types .= "s";
    }
    if ($mineOnly) {
        $filters[] = "fp.author_user_id = ?";
        $params[] = $viewerId;
        $types .= "i";
    }
    if ($search !== "") {
        $filters[] = "(LOWER(fp.title) LIKE LOWER(?) OR LOWER(fp.body) LIKE LOWER(?) OR LOWER(u.full_name) LIKE LOWER(?))";
        $like = "%" . $search . "%";
        array_push($params, $like, $like, $like);
        $types .= "sss";
    }

    $fromSql = " FROM forum_posts fp
                 INNER JOIN users u ON u.user_id = fp.author_user_id
                 INNER JOIN listing_categories c ON c.category_id = fp.category_id
                 INNER JOIN transaction_types tt ON tt.transaction_type_id = fp.transaction_type_id";
    $whereSql = $filters === [] ? "" : " WHERE " . implode(" AND ", $filters);

    $countStmt = appdb_prepare($conn, "SELECT COUNT(*)" . $fromSql . $whereSql);
    $countParams = $params;
    if (!$countStmt || !forumBindParams($countStmt, $types, $countParams) || !appdb_stmt_execute($countStmt)) {
        if ($countStmt) {
            appdb_stmt_close($countStmt);
        }
        appdb_close($conn);
        forumJsonResponse(500, ["success" => false, "message" => "Unable to load forum posts."]);
    }
    $total = 0;
    appdb_stmt_bind_result($countStmt, $total);
    appdb_stmt_fetch($countStmt);
    appdb_stmt_close($countStmt);

    $total = (int) $total;
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $queryParams = array_merge($params, [$perPage, $offset]);
    $queryTypes = $types . "ii";
    $stmt = appdb_prepare(
        $conn,
        "SELECT fp.post_id, fp.author_user_id, fp.title, fp.body, fp.budget, fp.status, fp.created_at,
                u.full_name AS author_name, u.username AS author_username, u.avatar_path AS author_avatar,
                c.name AS category_name, tt.name AS tx_type_name,
                (SELECT COUNT(*) FROM forum_comments fc WHERE fc.post_id = fp.post_id) AS comment_count
         " . $fromSql . $whereSql . "
         ORDER BY (fp.status = 'open') DESC, fp.created_at DESC, fp.post_id DESC
         LIMIT ? OFFSET ?"
    );
    if (!$stmt || !forumBindParams($stmt, $queryTypes, $queryParams) || !appdb_stmt_execute($stmt)) {
        if ($stmt) {
            appdb_stmt_close($stmt);
        }
        appdb_close($conn);
        forumJsonResponse(500, ["success" => false, "message" => "Unable to load forum posts."]);
    }

    $res = appdb_stmt_get_result($stmt);
    $posts = [];
    if ($res) {
        while ($row = appdb_fetch_assoc($res)) {
            $authorId = (int) $row["author_user_id"];
            $posts[] = [
                "postId" => (int) $row["post_id"],
                "title" => (string) $row["title"],
                "body" => (string) $row["body"],
                "budget" => $row["budget"] !== null ? (float) $row["budget"] : null,
                "status" => (string) $row["status"],
                "category" => (string) $row["category_name"],
                "transactionType" => (string) $row["tx_type_name"],
                "authorName" => (string) $row["author_name"],
                "authorUsername" => (string) $row["author_username"],
                "authorAvatar" => $row["author_avatar"] ? (string) $row["author_avatar"] : null,
                "commentCount" => (int) $row["comment_count"],
                "createdAt" => date("M j, Y · g:i A", strtotime((string) $row["created_at"])),
                "canManage" => $viewerId > 0 && ($viewerId === $authorId || $viewerIsAdmin),
            ];
        }
        appdb_free_result($res);
    }
    appdb_stmt_close($stmt);
    appdb_close($conn);
    forumJsonResponse(200, [
        "success" => true,
        "posts" => $posts,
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
    forumJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

if ($viewerId < 1) {
    appdb_close($conn);
    forumJsonResponse(401, ["success" => false, "message" => "Sign in to post or comment in the forum."]);
}

if (!isValidCsrfToken($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    appdb_close($conn);
    forumJsonResponse(419, ["success" => false, "message" => "Refresh the page and try again."]);
}

$contentType = strtolower((string) ($_SERVER["CONTENT_TYPE"] ?? ""));
$payload = str_contains($contentType, "application/json")
    ? (json_decode(file_get_contents("php://input") ?: "", true) ?: [])
    : $_POST;

$action = (string) ($payload["action"] ?? "");

if ($action === "create_post") {
    $title = trim((string) ($payload["title"] ?? ""));
    $body = trim((string) ($payload["body"] ?? ""));
    $category = trim((string) ($payload["category"] ?? ""));
    $transactionType = trim((string) ($payload["transaction_type"] ?? "Selling"));
    $budgetRaw = trim((string) ($payload["budget"] ?? ""));

    if ($title === "" || mb_strlen($title, "UTF-8") > 150) {
        appdb_close($conn);
        forumJsonResponse(422, ["success" => false, "message" => "Enter a title up to 150 characters."]);
    }
    if ($body === "" || mb_strlen($body, "UTF-8") > 3000) {
        appdb_close($conn);
        forumJsonResponse(422, ["success" => false, "message" => "Describe what you are looking for (max 3000 characters)."]);
    }

    $budget = null;
    if ($budgetRaw !== "") {
        if (!is_numeric($budgetRaw) || (float) $budgetRaw < 0 || (float) $budgetRaw > 1000000) {
            appdb_close($conn);
            forumJsonResponse(422, ["success" => false, "message" => "Enter a valid budget amount."]);
        }
        $budget = round((float) $budgetRaw, 2);
    }

    $categoryId = forumResolveLookupId($conn, "listing_categories", "category_id", $category);
    $txTypeId = forumResolveLookupId($conn, "transaction_types", "transaction_type_id", $transactionType);
    if ($categoryId === null || $txTypeId === null) {
        appdb_close($conn);
        forumJsonResponse(422, ["success" => false, "message" => "Choose a valid category and transaction type."]);
    }

    $stmt = appdb_prepare(
        $conn,
        "INSERT INTO forum_posts (author_user_id, category_id, transaction_type_id, title, body, budget)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        appdb_close($conn);
        forumJsonResponse(500, ["success" => false, "message" => "Unable to publish forum post."]);
    }
    $budgetStr = $budget === null ? null : number_format($budget, 2, ".", "");
    appdb_stmt_bind_param($stmt, "iiisss", $viewerId, $categoryId, $txTypeId, $title, $body, $budgetStr);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        appdb_close($conn);
        forumJsonResponse(500, ["success" => false, "message" => "Unable to publish forum post."]);
    }
    $postId = (int) appdb_insert_id($conn);
    appdb_stmt_close($stmt);
    appdb_close($conn);
    forumJsonResponse(201, ["success" => true, "postId" => $postId, "message" => "Request posted to the forum."]);
}

if ($action === "update_status") {
    $postId = filter_var($payload["post_id"] ?? null, FILTER_VALIDATE_INT);
    $newStatus = (string) ($payload["status"] ?? "");
    if ($postId === false || $postId < 1 || !in_array($newStatus, ["open", "fulfilled", "closed"], true)) {
        appdb_close($conn);
        forumJsonResponse(422, ["success" => false, "message" => "Invalid post or status."]);
    }

    $sql = $viewerIsAdmin
        ? "UPDATE forum_posts SET status = ? WHERE post_id = ?"
        : "UPDATE forum_posts SET status = ? WHERE post_id = ? AND author_user_id = ?";
    $stmt = appdb_prepare($conn, $sql);
    if (!$stmt) {
        appdb_close($conn);
        forumJsonResponse(500, ["success" => false, "message" => "Unable to update post status."]);
    }
    if ($viewerIsAdmin) {
        appdb_stmt_bind_param($stmt, "si", $newStatus, $postId);
    } else {
        appdb_stmt_bind_param($stmt, "sii", $newStatus, $postId, $viewerId);
    }
    appdb_stmt_execute($stmt);
    $updated = appdb_stmt_affected_rows($stmt) > 0;
    appdb_stmt_close($stmt);
    appdb_close($conn);
    if (!$updated) {
        forumJsonResponse(404, ["success" => false, "message" => "Post not found or permission denied."]);
    }
    forumJsonResponse(200, ["success" => true, "status" => $newStatus]);
}

if ($action === "delete_post") {
    $postId = filter_var($payload["post_id"] ?? null, FILTER_VALIDATE_INT);
    if ($postId === false || $postId < 1) {
        appdb_close($conn);
        forumJsonResponse(422, ["success" => false, "message" => "Invalid post."]);
    }

    $sql = $viewerIsAdmin
        ? "DELETE FROM forum_posts WHERE post_id = ?"
        : "DELETE FROM forum_posts WHERE post_id = ? AND author_user_id = ?";
    $stmt = appdb_prepare($conn, $sql);
    if (!$stmt) {
        appdb_close($conn);
        forumJsonResponse(500, ["success" => false, "message" => "Unable to delete post."]);
    }
    if ($viewerIsAdmin) {
        appdb_stmt_bind_param($stmt, "i", $postId);
    } else {
        appdb_stmt_bind_param($stmt, "ii", $postId, $viewerId);
    }
    appdb_stmt_execute($stmt);
    $deleted = appdb_stmt_affected_rows($stmt) > 0;
    appdb_stmt_close($stmt);
    appdb_close($conn);
    if (!$deleted) {
        forumJsonResponse(404, ["success" => false, "message" => "Post not found or permission denied."]);
    }
    forumJsonResponse(200, ["success" => true, "message" => "Forum post removed."]);
}

if ($action === "create_comment") {
    $postId = filter_var($payload["post_id"] ?? null, FILTER_VALIDATE_INT);
    $commentText = trim((string) ($payload["comment_text"] ?? ""));
    $offerPriceRaw = trim((string) ($payload["offer_price"] ?? ""));
    $attachedListingRaw = trim((string) ($payload["attached_listing_id"] ?? ""));

    if ($postId === false || $postId < 1 || $commentText === "" || mb_strlen($commentText, "UTF-8") > 2000) {
        appdb_close($conn);
        forumJsonResponse(422, ["success" => false, "message" => "Enter a comment or offer (max 2000 characters)."]);
    }

    $offerPriceStr = null;
    if ($offerPriceRaw !== "") {
        if (!is_numeric($offerPriceRaw) || (float) $offerPriceRaw < 0 || (float) $offerPriceRaw > 1000000) {
            appdb_close($conn);
            forumJsonResponse(422, ["success" => false, "message" => "Enter a valid offer price."]);
        }
        $offerPriceStr = number_format(round((float) $offerPriceRaw, 2), 2, ".", "");
    }

    $attachedListingId = null;
    if ($attachedListingRaw !== "") {
        $lid = filter_var($attachedListingRaw, FILTER_VALIDATE_INT);
        if ($lid === false || $lid < 1) {
            appdb_close($conn);
            forumJsonResponse(422, ["success" => false, "message" => "Invalid listing selected."]);
        }
        // Verify the attached listing belongs to the commenting seller
        $ownStmt = appdb_prepare(
            $conn,
            "SELECT listing_id FROM marketplace_listings WHERE listing_id = ? AND seller_user_id = ? LIMIT 1"
        );
        if (!$ownStmt) {
            appdb_close($conn);
            forumJsonResponse(500, ["success" => false, "message" => "Unable to verify listing."]);
        }
        appdb_stmt_bind_param($ownStmt, "ii", $lid, $viewerId);
        appdb_stmt_execute($ownStmt);
        appdb_stmt_store_result($ownStmt);
        $ownsListing = appdb_stmt_num_rows($ownStmt) === 1;
        appdb_stmt_close($ownStmt);
        if (!$ownsListing) {
            appdb_close($conn);
            forumJsonResponse(403, ["success" => false, "message" => "You can only attach your own listings."]);
        }
        $attachedListingId = (int) $lid;
    }

    $uploadRes = forumHandleOptionalImageUpload();
    if (!$uploadRes["ok"]) {
        appdb_close($conn);
        forumJsonResponse($uploadRes["status"], ["success" => false, "message" => $uploadRes["error"]]);
    }
    $imagePathParam = $uploadRes["url"];

    $stmt = appdb_prepare(
        $conn,
        "INSERT INTO forum_comments (post_id, author_user_id, attached_listing_id, offer_price, comment_text, image_path)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        if ($imagePathParam !== null) {
            storageDeleteImage($imagePathParam);
        }
        appdb_close($conn);
        forumJsonResponse(500, ["success" => false, "message" => "Unable to post comment."]);
    }
    appdb_stmt_bind_param($stmt, "iiisss", $postId, $viewerId, $attachedListingId, $offerPriceStr, $commentText, $imagePathParam);
    if (!appdb_stmt_execute($stmt)) {
        appdb_stmt_close($stmt);
        if ($imagePathParam !== null) {
            storageDeleteImage($imagePathParam);
        }
        appdb_close($conn);
        forumJsonResponse(500, ["success" => false, "message" => "Unable to post comment."]);
    }
    $commentId = (int) appdb_insert_id($conn);
    appdb_stmt_close($stmt);
    appdb_close($conn);
    forumJsonResponse(201, [
        "success" => true,
        "commentId" => $commentId,
        "imagePath" => $imagePathParam,
        "message" => "Offer posted."
    ]);
}

if ($action === "delete_comment") {
    $commentId = filter_var($payload["comment_id"] ?? null, FILTER_VALIDATE_INT);
    if ($commentId === false || $commentId < 1) {
        appdb_close($conn);
        forumJsonResponse(422, ["success" => false, "message" => "Invalid comment."]);
    }

    $existingImg = null;
    $imgSql = $viewerIsAdmin
        ? "SELECT image_path FROM forum_comments WHERE comment_id = ? LIMIT 1"
        : "SELECT image_path FROM forum_comments WHERE comment_id = ? AND author_user_id = ? LIMIT 1";
    $imgStmt = appdb_prepare($conn, $imgSql);
    if ($imgStmt) {
        if ($viewerIsAdmin) {
            appdb_stmt_bind_param($imgStmt, "i", $commentId);
        } else {
            appdb_stmt_bind_param($imgStmt, "ii", $commentId, $viewerId);
        }
        if (appdb_stmt_execute($imgStmt)) {
            appdb_stmt_bind_result($imgStmt, $existingImg);
            appdb_stmt_fetch($imgStmt);
        }
        appdb_stmt_close($imgStmt);
    }

    $sql = $viewerIsAdmin
        ? "DELETE FROM forum_comments WHERE comment_id = ?"
        : "DELETE FROM forum_comments WHERE comment_id = ? AND author_user_id = ?";
    $stmt = appdb_prepare($conn, $sql);
    if (!$stmt) {
        appdb_close($conn);
        forumJsonResponse(500, ["success" => false, "message" => "Unable to delete comment."]);
    }
    if ($viewerIsAdmin) {
        appdb_stmt_bind_param($stmt, "i", $commentId);
    } else {
        appdb_stmt_bind_param($stmt, "ii", $commentId, $viewerId);
    }
    appdb_stmt_execute($stmt);
    $deleted = appdb_stmt_affected_rows($stmt) > 0;
    appdb_stmt_close($stmt);
    appdb_close($conn);
    if (!$deleted) {
        forumJsonResponse(404, ["success" => false, "message" => "Comment not found or permission denied."]);
    }
    if (is_string($existingImg) && $existingImg !== "") {
        storageDeleteImage($existingImg);
    }
    forumJsonResponse(200, ["success" => true, "message" => "Comment deleted."]);
}

appdb_close($conn);
forumJsonResponse(422, ["success" => false, "message" => "Invalid forum action."]);
