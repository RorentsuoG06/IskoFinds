<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";
require_once __DIR__ . "/../../src/Services/ModerationService.php";
require_once __DIR__ . "/../../src/Services/NotificationService.php";

header("Content-Type: application/json; charset=UTF-8");
ensureSessionStarted();
restoreRememberedSession();

function reportsJsonResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function reportsBindParams(AppDatabaseStatement $statement, string $types, array &$params): bool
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

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    if (!isAuthenticated()) {
        appdb_close($conn);
        reportsJsonResponse(401, ["success" => false, "message" => "Sign in to view moderation reports."]);
    }
    if (!isAdmin()) {
        appdb_close($conn);
        reportsJsonResponse(403, ["success" => false, "message" => "Administrator access required."]);
    }

    $status = (string) ($_GET["status"] ?? "pending");
    $page = filter_var($_GET["page"] ?? 1, FILTER_VALIDATE_INT);
    $statuses = ["pending", "reviewed", "dismissed", "actioned"];
    if (
        ($status !== "all" && !in_array($status, $statuses, true)) ||
        $page === false ||
        $page < 1
    ) {
        appdb_close($conn);
        reportsJsonResponse(422, ["success" => false, "message" => "Invalid report filter or page."]);
    }

    $filterSql = $status === "all" ? "" : " WHERE status = ?";
    $countStmt = appdb_prepare($conn, "SELECT COUNT(*) FROM marketplace_reports" . $filterSql);
    $countParams = $status === "all" ? [] : [$status];
    $countTypes = $status === "all" ? "" : "s";
    if (
        !$countStmt ||
        !reportsBindParams($countStmt, $countTypes, $countParams) ||
        !appdb_stmt_execute($countStmt)
    ) {
        error_log("Unable to count marketplace moderation reports.");
        if ($countStmt) {
            appdb_stmt_close($countStmt);
        }
        appdb_close($conn);
        reportsJsonResponse(500, ["success" => false, "message" => "Unable to load reports."]);
    }

    $total = 0;
    appdb_stmt_bind_result($countStmt, $total);
    appdb_stmt_fetch($countStmt);
    appdb_stmt_close($countStmt);

    $perPage = 20;
    $total = (int) $total;
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;
    $query = "SELECT r.report_id, r.target_type, r.listing_id, r.reported_user_id,
                     r.listing_name_snapshot, r.reported_username_snapshot, r.reason,
                     r.details, r.status, r.moderator_note, r.created_at,
                     reporter.username AS reporter_username,
                     reported.user_id AS reported_user_exists_id,
                     reported.is_suspended AS reported_user_is_suspended,
                     reported.warning_count AS reported_user_warning_count,
                     reported.is_admin AS reported_user_is_admin
              FROM marketplace_reports r
              INNER JOIN users reporter ON reporter.user_id = r.reporter_user_id
              LEFT JOIN users reported ON reported.user_id = r.reported_user_id"
        . ($status === "all" ? "" : " WHERE r.status = ?") .
        " ORDER BY (r.status = 'pending') DESC, r.created_at DESC, r.report_id DESC
          LIMIT ? OFFSET ?";
    $stmt = appdb_prepare($conn, $query);
    $params = $status === "all" ? [$perPage, $offset] : [$status, $perPage, $offset];
    $types = $status === "all" ? "ii" : "sii";
    if (!$stmt || !reportsBindParams($stmt, $types, $params) || !appdb_stmt_execute($stmt)) {
        error_log("Unable to load marketplace moderation reports.");
        if ($stmt) {
            appdb_stmt_close($stmt);
        }
        appdb_close($conn);
        reportsJsonResponse(500, ["success" => false, "message" => "Unable to load reports."]);
    }

    $result = appdb_stmt_get_result($stmt);
    if (!$result) {
        error_log("Unable to read marketplace moderation reports: " . appdb_stmt_error($stmt));
        appdb_stmt_close($stmt);
        appdb_close($conn);
        reportsJsonResponse(500, ["success" => false, "message" => "Unable to load reports."]);
    }

    $reports = [];
    while ($report = appdb_fetch_assoc($result)) {
        $report["report_id"] = (int) $report["report_id"];
        $report["listing_id"] = $report["listing_id"] === null ? null : (int) $report["listing_id"];
        $report["reported_user_id"] = $report["reported_user_id"] === null
            ? null
            : (int) $report["reported_user_id"];
        $report["reported_user_exists"] = $report["reported_user_exists_id"] !== null;
        $report["reported_user_is_suspended"] = moderationDbBool($report["reported_user_is_suspended"] ?? false);
        $report["reported_user_warning_count"] = (int) ($report["reported_user_warning_count"] ?? 0);
        $report["reported_user_is_admin"] = moderationDbBool($report["reported_user_is_admin"] ?? false);
        unset($report["reported_user_exists_id"]);
        $report["created_at"] = formatUtcTimestamp((string) ($report["created_at"] ?? ""), "M j, Y · g:i A");
        $reports[] = $report;
    }

    appdb_free_result($result);
    appdb_stmt_close($stmt);
    appdb_close($conn);
    reportsJsonResponse(200, [
        "success" => true,
        "reports" => $reports,
        "pagination" => [
            "page" => $page,
            "perPage" => $perPage,
            "total" => $total,
            "totalPages" => $totalPages
        ]
    ]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    appdb_close($conn);
    reportsJsonResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

if (!isAuthenticated()) {
    appdb_close($conn);
    reportsJsonResponse(401, ["success" => false, "message" => "Sign in to submit or review a report."]);
}
if (!isValidCsrfToken($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    appdb_close($conn);
    reportsJsonResponse(419, ["success" => false, "message" => "Refresh the page and try again."]);
}

$action = (string) ($_POST["action"] ?? "create");
if ($action === "review") {
    if (!isAdmin()) {
        appdb_close($conn);
        reportsJsonResponse(403, ["success" => false, "message" => "Administrator access required."]);
    }

    $reportId = filter_var($_POST["report_id"] ?? null, FILTER_VALIDATE_INT);
    $status = (string) ($_POST["status"] ?? "");
    $moderatorNote = trim((string) ($_POST["moderator_note"] ?? ""));
    $enforcementAction = trim((string) ($_POST["enforcement_action"] ?? "none"));
    $allowedStatuses = ["pending", "reviewed", "dismissed", "actioned"];
    if (
        $reportId === false ||
        $reportId < 1 ||
        !in_array($status, $allowedStatuses, true) ||
        !in_array($enforcementAction, moderationAllowedActions(), true) ||
        strlen($moderatorNote) > 8000 ||
        preg_match('//u', $moderatorNote) !== 1
    ) {
        appdb_close($conn);
        reportsJsonResponse(422, ["success" => false, "message" => "Check the report status, enforcement action, and note."]);
    }

    $lookupStmt = appdb_prepare(
        $conn,
        "SELECT report_id, target_type, listing_id, reported_user_id,
                listing_name_snapshot, reported_username_snapshot, reason
         FROM marketplace_reports
         WHERE report_id = ?
         LIMIT 1"
    );
    if (!$lookupStmt) {
        error_log("Unable to prepare moderation report lookup.");
        appdb_close($conn);
        reportsJsonResponse(500, ["success" => false, "message" => "Unable to update the report."]);
    }
    appdb_stmt_bind_param($lookupStmt, "i", $reportId);
    if (!appdb_stmt_execute($lookupStmt)) {
        error_log("Unable to look up moderation report: " . appdb_stmt_error($lookupStmt));
        appdb_stmt_close($lookupStmt);
        appdb_close($conn);
        reportsJsonResponse(500, ["success" => false, "message" => "Unable to update the report."]);
    }
    $lookupResult = appdb_stmt_get_result($lookupStmt);
    $reportRow = $lookupResult ? appdb_fetch_assoc($lookupResult) : null;
    if ($lookupResult) {
        appdb_free_result($lookupResult);
    }
    appdb_stmt_close($lookupStmt);
    if (!$reportRow) {
        appdb_close($conn);
        reportsJsonResponse(404, ["success" => false, "message" => "Report not found."]);
    }

    $reasonLabels = [
        "scam" => "Scam or fraudulent activity",
        "prohibited_item" => "Prohibited or unsafe item",
        "misleading_listing" => "Misleading listing information",
        "harassment" => "Harassment or inappropriate behavior",
        "other" => "Marketplace policy violation",
    ];
    $reasonLabel = $reasonLabels[(string) ($reportRow["reason"] ?? "")] ?? "Marketplace policy violation";
    $listingTitle = (string) ($reportRow["listing_name_snapshot"] ?? "Reported item");
    $contextSummary = "Report #{$reportId} — {$reasonLabel} (Listing: {$listingTitle})";
    $defaultReason = "Your account or listing (\"{$listingTitle}\") was reported for: {$reasonLabel}.";

    $isSellerReport = ($reportRow["target_type"] ?? "") === "seller";
    $moderatorId = (int) $_SESSION["user_id"];
    $enforcement = moderationApplyEnforcement($conn, [
        "action" => $enforcementAction,
        "moderator_id" => $moderatorId,
        "target_user_id" => $reportRow["reported_user_id"] !== null ? (int) $reportRow["reported_user_id"] : null,
        "listing_id" => $reportRow["listing_id"] !== null ? (int) $reportRow["listing_id"] : null,
        "context_summary" => $contextSummary,
        "default_reason" => $defaultReason,
        "moderator_note" => $moderatorNote,
        "link_url" => $isSellerReport ? "profile.php" : "my_listings.php",
    ]);
    if (!$enforcement["ok"]) {
        appdb_close($conn);
        reportsJsonResponse((int) ($enforcement["httpStatus"] ?? 422), [
            "success" => false,
            "message" => (string) ($enforcement["error"] ?? "Unable to apply enforcement action."),
        ]);
    }

    if ($enforcementAction !== "none" && $status === "pending") {
        $status = "actioned";
    }

    $stmt = appdb_prepare(
        $conn,
        "UPDATE marketplace_reports
         SET status = ?, moderator_user_id = ?, moderator_note = ?,
             reviewed_at = CASE WHEN ? = 'pending' THEN NULL ELSE CURRENT_TIMESTAMP END
         WHERE report_id = ?"
    );
    if (!$stmt) {
        error_log("Unable to prepare moderation report update.");
        appdb_close($conn);
        reportsJsonResponse(500, ["success" => false, "message" => "Unable to update the report."]);
    }

    appdb_stmt_bind_param($stmt, "sissi", $status, $moderatorId, $moderatorNote, $status, $reportId);
    if (!appdb_stmt_execute($stmt)) {
        error_log("Unable to update moderation report: " . appdb_stmt_error($stmt));
        appdb_stmt_close($stmt);
        appdb_close($conn);
        reportsJsonResponse(500, ["success" => false, "message" => "Unable to update the report."]);
    }
    appdb_stmt_close($stmt);

    $notificationSent = (bool) ($enforcement["notificationSent"] ?? false);
    if (
        $enforcementAction === "none" &&
        $status === "actioned" &&
        $reportRow["reported_user_id"] !== null &&
        (int) $reportRow["reported_user_id"] > 0
    ) {
        $flagTitle = $isSellerReport ? "Account Flagged by Admin" : "Listing Flagged by Admin";
        $flagBody = $moderatorNote !== ""
            ? "{$contextSummary}. Note: {$moderatorNote}"
            : $defaultReason;
        $notificationSent = createUserNotification(
            $conn,
            (int) $reportRow["reported_user_id"],
            "moderation_flagged",
            $flagTitle,
            $flagBody,
            $isSellerReport ? "profile.php" : "my_listings.php"
        );
    }

    appdb_close($conn);

    reportsJsonResponse(200, [
        "success" => true,
        "reportId" => (int) $reportId,
        "status" => $status,
        "enforcement" => [
            "actionApplied" => $enforcement["actionApplied"],
            "summary" => $enforcement["summary"],
            "emailSent" => $enforcement["emailSent"],
            "emailError" => $enforcement["emailError"],
            "chatWarning" => $enforcement["chatWarning"],
            "notificationSent" => $notificationSent,
        ],
    ]);
}

if ($action !== "create") {
    appdb_close($conn);
    reportsJsonResponse(422, ["success" => false, "message" => "Invalid report action."]);
}

$listingId = filter_var($_POST["listing_id"] ?? null, FILTER_VALIDATE_INT);
$targetType = (string) ($_POST["target_type"] ?? "");
$reason = (string) ($_POST["reason"] ?? "");
$details = trim((string) ($_POST["details"] ?? ""));
$allowedTargets = ["listing", "seller"];
$allowedReasons = ["scam", "prohibited_item", "misleading_listing", "harassment", "other"];
if (
    $listingId === false ||
    $listingId < 1 ||
    !in_array($targetType, $allowedTargets, true) ||
    !in_array($reason, $allowedReasons, true) ||
    strlen($details) > 4000 ||
    preg_match('//u', $details) !== 1
) {
    appdb_close($conn);
    reportsJsonResponse(422, ["success" => false, "message" => "Check the report details and try again."]);
}

$lookupStmt = appdb_prepare(
    $conn,
    "SELECT l.name, l.seller_user_id, u.username
     FROM marketplace_listings l
     INNER JOIN users u ON u.user_id = l.seller_user_id
     WHERE l.listing_id = ? AND l.approval_status = 'approved'
     LIMIT 1"
);
if (!$lookupStmt) {
    error_log("Unable to prepare report target lookup.");
    appdb_close($conn);
    reportsJsonResponse(500, ["success" => false, "message" => "Unable to submit the report."]);
}
appdb_stmt_bind_param($lookupStmt, "i", $listingId);
if (!appdb_stmt_execute($lookupStmt)) {
    error_log("Unable to look up report target: " . appdb_stmt_error($lookupStmt));
    appdb_stmt_close($lookupStmt);
    appdb_close($conn);
    reportsJsonResponse(500, ["success" => false, "message" => "Unable to submit the report."]);
}

$listingName = "";
$sellerId = 0;
$sellerUsername = "";
appdb_stmt_bind_result($lookupStmt, $listingName, $sellerId, $sellerUsername);
$listingFound = appdb_stmt_fetch($lookupStmt);
appdb_stmt_close($lookupStmt);
if (!$listingFound) {
    appdb_close($conn);
    reportsJsonResponse(404, ["success" => false, "message" => "That listing is no longer available."]);
}

$reporterId = (int) $_SESSION["user_id"];
if ((int) $sellerId === $reporterId) {
    appdb_close($conn);
    reportsJsonResponse(422, ["success" => false, "message" => "You cannot report your own listing or account."]);
}

$duplicateStmt = appdb_prepare(
    $conn,
    "SELECT report_id
     FROM marketplace_reports
     WHERE reporter_user_id = ? AND listing_id = ? AND target_type = ?
     LIMIT 1"
);
if (!$duplicateStmt) {
    error_log("Unable to prepare duplicate report check.");
    appdb_close($conn);
    reportsJsonResponse(500, ["success" => false, "message" => "Unable to submit the report."]);
}
appdb_stmt_bind_param($duplicateStmt, "iis", $reporterId, $listingId, $targetType);
if (!appdb_stmt_execute($duplicateStmt)) {
    error_log("Unable to check for duplicate report: " . appdb_stmt_error($duplicateStmt));
    appdb_stmt_close($duplicateStmt);
    appdb_close($conn);
    reportsJsonResponse(500, ["success" => false, "message" => "Unable to submit the report."]);
}
appdb_stmt_store_result($duplicateStmt);
$alreadyReported = appdb_stmt_num_rows($duplicateStmt) > 0;
appdb_stmt_close($duplicateStmt);
if ($alreadyReported) {
    appdb_close($conn);
    reportsJsonResponse(409, ["success" => false, "message" => "You have already reported this listing or seller."]);
}

$insertStmt = appdb_prepare(
    $conn,
    "INSERT INTO marketplace_reports
        (reporter_user_id, listing_id, reported_user_id, target_type,
         listing_name_snapshot, reported_username_snapshot, reason, details)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
);
if (!$insertStmt) {
    error_log("Unable to prepare marketplace report submission.");
    appdb_close($conn);
    reportsJsonResponse(500, ["success" => false, "message" => "Unable to submit the report."]);
}

$detailsValue = $details === "" ? null : $details;
appdb_stmt_bind_param(
    $insertStmt,
    "iiisssss",
    $reporterId,
    $listingId,
    $sellerId,
    $targetType,
    $listingName,
    $sellerUsername,
    $reason,
    $detailsValue
);
if (!appdb_stmt_execute($insertStmt)) {
    $duplicate = appdb_stmt_errno($insertStmt) === 1062;
    if (!$duplicate) {
        error_log("Unable to save marketplace report: " . appdb_stmt_error($insertStmt));
    }
    appdb_stmt_close($insertStmt);
    appdb_close($conn);
    if ($duplicate) {
        reportsJsonResponse(409, ["success" => false, "message" => "You have already reported this listing or seller."]);
    }
    reportsJsonResponse(500, ["success" => false, "message" => "Unable to submit the report."]);
}

$reportId = appdb_insert_id($conn);
appdb_stmt_close($insertStmt);
appdb_close($conn);
reportsJsonResponse(201, ["success" => true, "reportId" => (int) $reportId]);
