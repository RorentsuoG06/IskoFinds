<?php
declare(strict_types=1);

// Never leak HTML-formatted PHP warnings/fatals into JSON API responses.
ini_set("display_errors", "0");
ini_set("html_errors", "0");
if (ob_get_level() === 0) {
    ob_start();
}

require_once __DIR__ . "/../../config/app.php";
require_once __DIR__ . "/../../src/Services/ResendService.php";
require_once __DIR__ . "/../../src/Services/NotificationService.php";

use App\Core\Database;
use App\Core\Session;
use App\Models\AdminModel;

header("Content-Type: application/json; charset=UTF-8");

function adminApiResponse(int $statusCode, array $payload): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header("Content-Type: application/json; charset=UTF-8");
    }
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    Session::start();

    if (!Session::isAuthenticated()) {
        adminApiResponse(401, ["success" => false, "message" => "Authentication required."]);
    }

    if (!Session::isAdmin()) {
        adminApiResponse(403, ["success" => false, "message" => "Administrator access required."]);
    }

    $method = strtoupper($_SERVER["REQUEST_METHOD"] ?? "GET");
    $model = new AdminModel();
} catch (Throwable $e) {
    error_log("Admin API bootstrap error: " . $e->getMessage());
    adminApiResponse(503, ["success" => false, "message" => "Unable to connect to the database. Please try again."]);
}

if ($method === "GET") {
    $resource = (string) ($_GET["resource"] ?? "overview");
    $search = trim((string) ($_GET["search"] ?? ""));
    $page = max(1, (int) ($_GET["page"] ?? 1));

    try {
        switch ($resource) {
            case "overview":
                adminApiResponse(200, [
                    "success" => true,
                    "stats" => $model->getDashboardStats(),
                    "recent" => $model->getRecentActivity(),
                ]);

            case "users":
                $role = (string) ($_GET["role"] ?? "all");
                if (!in_array($role, ["all", "admin", "student"], true)) {
                    $role = "all";
                }
                adminApiResponse(200, [
                    "success" => true,
                    "data" => $model->listUsers($search, $role, $page, 12),
                ]);

            case "listings":
                $category = (string) ($_GET["category"] ?? "all");
                $txType = (string) ($_GET["transaction_type"] ?? "all");
                $approvalStatus = (string) ($_GET["approval_status"] ?? "all");
                if ($approvalStatus !== "all" && !in_array($approvalStatus, AdminModel::VALID_APPROVAL_STATUSES, true)) {
                    $approvalStatus = "all";
                }
                adminApiResponse(200, [
                    "success" => true,
                    "data" => $model->listListings($search, $category, $txType, $page, 12, $approvalStatus),
                ]);

            case "forum_posts":
                $category = (string) ($_GET["category"] ?? "all");
                $approvalStatus = (string) ($_GET["approval_status"] ?? "all");
                if ($approvalStatus !== "all" && !in_array($approvalStatus, AdminModel::VALID_APPROVAL_STATUSES, true)) {
                    $approvalStatus = "all";
                }
                adminApiResponse(200, [
                    "success" => true,
                    "data" => $model->listForumPosts($search, $category, $approvalStatus, $page, 12),
                ]);

            case "categories":
                adminApiResponse(200, [
                    "success" => true,
                    "categories" => $model->getCategoriesSummary(),
                ]);

            case "transactions":
                $status = (string) ($_GET["status"] ?? "all");
                if ($status !== "all" && !in_array($status, AdminModel::VALID_TRANSACTION_STATUSES, true)) {
                    $status = "all";
                }
                adminApiResponse(200, [
                    "success" => true,
                    "data" => $model->listTransactions($search, $status, $page, 12),
                ]);

            case "inquiries":
                adminApiResponse(200, [
                    "success" => true,
                    "data" => $model->listInquiries($search, $page, 12),
                ]);

            default:
                adminApiResponse(400, ["success" => false, "message" => "Unknown resource."]);
        }
    } catch (Throwable $e) {
        error_log("Admin API GET error: " . $e->getMessage());
        adminApiResponse(500, ["success" => false, "message" => "Unable to load admin records."]);
    }
}

if ($method === "POST") {
    $rawBody = file_get_contents("php://input");
    $body = json_decode($rawBody ?: "{}", true);
    if (!is_array($body)) {
        $body = $_POST;
    }

    $csrfToken = $_SERVER["HTTP_X_CSRF_TOKEN"] ?? ($body["csrf_token"] ?? null);
    if (!Session::isValidCsrf(is_string($csrfToken) ? $csrfToken : null)) {
        adminApiResponse(403, ["success" => false, "message" => "Invalid CSRF token. Please refresh the page."]);
    }

    $resource = (string) ($body["resource"] ?? "");
    $action = (string) ($body["action"] ?? "");
    $currentUserId = (int) ($_SESSION["user_id"] ?? 0);

    try {
        if ($resource === "users") {
            if ($action === "create" || $action === "update") {
                $userId = (int) ($body["user_id"] ?? 0);
                $fullName = trim((string) ($body["full_name"] ?? ""));
                $email = strtolower(trim((string) ($body["email"] ?? "")));
                $username = trim((string) ($body["username"] ?? ""));
                $hasAtomicCourse = array_key_exists("course", $body) || array_key_exists("year_level", $body);
                if ($hasAtomicCourse) {
                    $course = trim((string) ($body["course"] ?? ""));
                    $yearLevel = trim((string) ($body["year_level"] ?? ""));
                } else {
                    $legacyCourseYear = trim((string) ($body["course_year"] ?? ""));
                    $parts = $legacyCourseYear !== "" ? (preg_split('/\s*(?:·|-)\s*/u', $legacyCourseYear, 2) ?: [$legacyCourseYear]) : ["", ""];
                    $course = trim((string) ($parts[0] ?? ""));
                    $yearLevel = trim((string) ($parts[1] ?? ""));
                }
                $contactInfo = trim((string) ($body["contact_info"] ?? ""));
                $password = (string) ($body["password"] ?? "");
                $isAdmin = !empty($body["is_admin"]);

                if ($fullName === "" || $email === "" || $username === "") {
                    adminApiResponse(422, ["success" => false, "message" => "Full name, email, and username are required."]);
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, "@iskolarngbayan.pup.edu.ph")) {
                    adminApiResponse(422, ["success" => false, "message" => "Email must be a valid @iskolarngbayan.pup.edu.ph address."]);
                }
                if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
                    adminApiResponse(422, ["success" => false, "message" => "Username must be 3-50 characters (letters, numbers, _, ., -)."]);
                }
                if ($action === "create" && strlen($password) < 6) {
                    adminApiResponse(422, ["success" => false, "message" => "Password must be at least 6 characters for new accounts."]);
                }
                if ($action === "update" && $password !== "" && strlen($password) < 6) {
                    adminApiResponse(422, ["success" => false, "message" => "New password must be at least 6 characters."]);
                }
                if ($action === "update" && $userId <= 0) {
                    adminApiResponse(422, ["success" => false, "message" => "Invalid user ID."]);
                }
                if ($action === "update" && $userId === $currentUserId && !$isAdmin) {
                    adminApiResponse(422, ["success" => false, "message" => "You cannot remove your own administrator role."]);
                }

                $excludeId = $action === "update" ? $userId : null;
                if ($model->userExistsByEmailOrUsername($email, $username, $excludeId)) {
                    adminApiResponse(409, ["success" => false, "message" => "Another account already uses that email or username."]);
                }

                $payload = [
                    "full_name" => $fullName,
                    "email" => $email,
                    "username" => $username,
                    "course" => mb_substr($course, 0, 150),
                    "year_level" => mb_substr($yearLevel, 0, 30),
                    "contact_info" => $contactInfo,
                    "password" => $password,
                    "is_admin" => $isAdmin,
                ];

                if ($action === "create") {
                    $newId = $model->createUser($payload);
                    adminApiResponse(201, ["success" => true, "message" => "User account created.", "user_id" => $newId]);
                }

                $model->updateUser($userId, $payload);
                adminApiResponse(200, ["success" => true, "message" => "User account updated."]);
            }

            if ($action === "delete") {
                $userId = (int) ($body["user_id"] ?? 0);
                if ($userId <= 0) {
                    adminApiResponse(422, ["success" => false, "message" => "Invalid user ID."]);
                }
                if ($userId === $currentUserId) {
                    adminApiResponse(422, ["success" => false, "message" => "You cannot delete your own active admin account."]);
                }
                if (!$model->deleteUser($userId)) {
                    adminApiResponse(404, ["success" => false, "message" => "User not found."]);
                }
                adminApiResponse(200, ["success" => true, "message" => "User account deleted."]);
            }
        }

        if ($resource === "listings") {
            if ($action === "approve" || $action === "reject") {
                $listingId = (int) ($body["listing_id"] ?? 0);
                $note = trim((string) ($body["approval_note"] ?? ""));
                if ($listingId <= 0) {
                    adminApiResponse(422, ["success" => false, "message" => "Invalid listing ID."]);
                }
                if (mb_strlen($note, "UTF-8") > 500) {
                    adminApiResponse(422, ["success" => false, "message" => "Review note must be 500 characters or fewer."]);
                }

                $decision = $action === "approve" ? "approved" : "rejected";
                $reviewed = $model->reviewListingApproval($listingId, $decision, $currentUserId, $note);
                if ($reviewed === null) {
                    adminApiResponse(404, ["success" => false, "message" => "Listing not found."]);
                }

                $sellerIdForNotif = (int) ($reviewed["seller_user_id"] ?? 0);
                $listingTitleForNotif = (string) ($reviewed["name"] ?? "Your listing");
                if ($sellerIdForNotif > 0) {
                    $notifType = $decision === "approved" ? "listing_approved" : "listing_rejected";
                    $notifTitle = $decision === "approved" ? "Listing Approved" : "Listing Rejected";
                    $notifMessage = $decision === "approved"
                        ? "Your listing \"{$listingTitleForNotif}\" has been approved and is now live in the marketplace."
                        : "Your listing \"{$listingTitleForNotif}\" was not approved." . ($note !== "" ? " Reason: {$note}" : " Edit it in My Listings to resubmit.");
                    createUserNotification(
                        Database::getInstance()->getConnection(),
                        $sellerIdForNotif,
                        $notifType,
                        $notifTitle,
                        $notifMessage,
                        "my_listings.php"
                    );
                }

                $emailSent = false;
                if (!empty($reviewed["seller_email"])) {
                    try {
                        $emailResult = sendListingApprovalEmailWithResend(
                            (string) $reviewed["seller_email"],
                            (string) ($reviewed["seller_name"] ?? $reviewed["seller_username"] ?? ""),
                            (string) ($reviewed["name"] ?? "Your listing"),
                            $decision,
                            $note
                        );
                        $emailSent = (bool) ($emailResult["success"] ?? false);
                    } catch (Throwable $mailErr) {
                        error_log("Listing approval notice email failed: " . $mailErr->getMessage());
                    }
                }

                $verb = $decision === "approved" ? "approved and published to the marketplace" : "rejected";
                adminApiResponse(200, [
                    "success" => true,
                    "message" => "Listing #{$listingId} has been {$verb}.",
                    "approval_status" => $decision,
                    "email_sent" => $emailSent,
                ]);
            }

            if ($action === "create" || $action === "update") {
                $listingId = (int) ($body["listing_id"] ?? 0);
                $sellerUserId = (int) ($body["seller_user_id"] ?? $currentUserId);
                $name = trim((string) ($body["name"] ?? ""));
                $price = (float) ($body["price"] ?? -1);
                $txType = trim((string) ($body["transaction_type"] ?? "Selling"));
                $category = trim((string) ($body["category"] ?? ""));
                $condition = trim((string) ($body["item_condition"] ?? ""));
                $description = trim((string) ($body["description"] ?? ""));
                $imagePath = trim((string) ($body["image_path"] ?? ""));
                $approvalStatus = trim((string) ($body["approval_status"] ?? ($action === "create" ? "approved" : "")));
                $approvalNote = trim((string) ($body["approval_note"] ?? ""));

                if ($imagePath === "") {
                    $imagePath = "images/iskofinds-logo.png";
                }

                if ($name === "" || $description === "" || $sellerUserId <= 0) {
                    adminApiResponse(422, ["success" => false, "message" => "Seller, item name, and description are required."]);
                }
                if ($price < 0 || $price > 999999.99) {
                    adminApiResponse(422, ["success" => false, "message" => "Price must be between 0 and 999,999.99."]);
                }
                if (!in_array($txType, AdminModel::VALID_TRANSACTION_TYPES, true)) {
                    adminApiResponse(422, ["success" => false, "message" => "Invalid transaction type."]);
                }
                if (!in_array($category, AdminModel::VALID_CATEGORIES, true)) {
                    adminApiResponse(422, ["success" => false, "message" => "Invalid category."]);
                }
                if (!in_array($condition, AdminModel::VALID_CONDITIONS, true)) {
                    adminApiResponse(422, ["success" => false, "message" => "Invalid item condition."]);
                }
                if ($approvalStatus !== "" && !in_array($approvalStatus, AdminModel::VALID_APPROVAL_STATUSES, true)) {
                    adminApiResponse(422, ["success" => false, "message" => "Invalid approval status."]);
                }

                $payload = [
                    "seller_user_id" => $sellerUserId,
                    "name" => $name,
                    "price" => $price,
                    "transaction_type" => $txType,
                    "category" => $category,
                    "item_condition" => $condition,
                    "description" => $description,
                    "image_path" => $imagePath,
                    "reviewed_by_user_id" => $currentUserId,
                ];
                if ($approvalStatus !== "") {
                    $payload["approval_status"] = $approvalStatus;
                    $payload["approval_note"] = $approvalNote;
                }

                if ($action === "create") {
                    $newId = $model->createListing($payload);
                    adminApiResponse(201, ["success" => true, "message" => "Listing created.", "listing_id" => $newId]);
                }

                if ($listingId <= 0) {
                    adminApiResponse(422, ["success" => false, "message" => "Invalid listing ID."]);
                }
                $model->updateListing($listingId, $payload);
                adminApiResponse(200, ["success" => true, "message" => "Listing updated."]);
            }

            if ($action === "delete") {
                $listingId = (int) ($body["listing_id"] ?? 0);
                if ($listingId <= 0) {
                    adminApiResponse(422, ["success" => false, "message" => "Invalid listing ID."]);
                }
                if (!$model->deleteListing($listingId)) {
                    adminApiResponse(404, ["success" => false, "message" => "Listing not found."]);
                }
                adminApiResponse(200, ["success" => true, "message" => "Listing deleted."]);
            }
        }

        if ($resource === "categories" && $action === "reassign") {
            $fromCategory = trim((string) ($body["from_category"] ?? ""));
            $toCategory = trim((string) ($body["to_category"] ?? ""));
            if (
                $fromCategory === "" ||
                !in_array($toCategory, AdminModel::VALID_CATEGORIES, true) ||
                $fromCategory === $toCategory
            ) {
                adminApiResponse(422, ["success" => false, "message" => "Select two different valid categories."]);
            }
            $updatedCount = $model->reassignCategory($fromCategory, $toCategory);
            adminApiResponse(200, [
                "success" => true,
                "message" => "Reassigned {$updatedCount} listing(s) from {$fromCategory} to {$toCategory}.",
            ]);
        }

        if ($resource === "transactions") {
            $transactionId = (int) ($body["transaction_id"] ?? 0);
            if ($transactionId <= 0) {
                adminApiResponse(422, ["success" => false, "message" => "Invalid transaction ID."]);
            }

            if ($action === "update_status") {
                $status = (string) ($body["status"] ?? "");
                if (!in_array($status, AdminModel::VALID_TRANSACTION_STATUSES, true)) {
                    adminApiResponse(422, ["success" => false, "message" => "Invalid transaction status."]);
                }
                if (!$model->updateTransactionStatus($transactionId, $status)) {
                    adminApiResponse(404, ["success" => false, "message" => "Transaction not found."]);
                }
                adminApiResponse(200, ["success" => true, "message" => "Transaction status updated to {$status}."]);
            }

            if ($action === "delete") {
                if (!$model->deleteTransaction($transactionId)) {
                    adminApiResponse(404, ["success" => false, "message" => "Transaction not found."]);
                }
                adminApiResponse(200, ["success" => true, "message" => "Transaction record deleted."]);
            }
        }

        if ($resource === "forum_posts") {
            $postId = (int) ($body["post_id"] ?? 0);
            if ($postId <= 0) {
                adminApiResponse(422, ["success" => false, "message" => "Invalid forum post ID."]);
            }

            if ($action === "approve" || $action === "reject") {
                $note = trim((string) ($body["approval_note"] ?? ""));
                if (mb_strlen($note, "UTF-8") > 500) {
                    adminApiResponse(422, ["success" => false, "message" => "Review note must be 500 characters or fewer."]);
                }

                $decision = $action === "approve" ? "approved" : "rejected";
                $reviewed = $model->reviewForumPostApproval($postId, $decision, $currentUserId, $note);
                if ($reviewed === null) {
                    adminApiResponse(404, ["success" => false, "message" => "Forum post not found."]);
                }

                $authorIdForNotif = (int) ($reviewed["author_user_id"] ?? 0);
                $postTitleForNotif = (string) ($reviewed["title"] ?? "Your forum post");
                if ($authorIdForNotif > 0) {
                    $notifType = $decision === "approved" ? "forum_approved" : "forum_rejected";
                    $notifTitle = $decision === "approved" ? "Forum Post Approved" : "Forum Post Rejected";
                    $notifMessage = $decision === "approved"
                        ? "Your forum post \"{$postTitleForNotif}\" has been approved and is now live in the forum."
                        : "Your forum post \"{$postTitleForNotif}\" was not approved." . ($note !== "" ? " Reason: {$note}" : " Edit it in My Forum Posts to resubmit.");
                    createUserNotification(
                        Database::getInstance()->getConnection(),
                        $authorIdForNotif,
                        $notifType,
                        $notifTitle,
                        $notifMessage,
                        "my_forum_posts.php"
                    );
                }

                $emailSent = false;
                if (!empty($reviewed["author_email"])) {
                    try {
                        $emailResult = sendForumPostApprovalEmailWithResend(
                            (string) $reviewed["author_email"],
                            (string) ($reviewed["author_name"] ?? $reviewed["author_username"] ?? ""),
                            (string) ($reviewed["title"] ?? "Your forum post"),
                            $decision,
                            $note
                        );
                        $emailSent = (bool) ($emailResult["success"] ?? false);
                    } catch (Throwable $mailErr) {
                        error_log("Forum post approval notice email failed: " . $mailErr->getMessage());
                    }
                }

                $verb = $decision === "approved" ? "approved and published to the forum" : "rejected";
                adminApiResponse(200, [
                    "success" => true,
                    "message" => "Forum post #{$postId} has been {$verb}.",
                    "approval_status" => $decision,
                    "email_sent" => $emailSent,
                ]);
            }

            if ($action === "delete") {
                if (!$model->deleteForumPost($postId)) {
                    adminApiResponse(404, ["success" => false, "message" => "Forum post not found."]);
                }
                adminApiResponse(200, ["success" => true, "message" => "Forum post deleted."]);
            }
        }

        if ($resource === "inquiries" && $action === "delete") {
            $inquiryId = (int) ($body["inquiry_id"] ?? 0);
            if ($inquiryId <= 0) {
                adminApiResponse(422, ["success" => false, "message" => "Invalid inquiry ID."]);
            }
            if (!$model->deleteInquiry($inquiryId)) {
                adminApiResponse(404, ["success" => false, "message" => "Inquiry not found."]);
            }
            adminApiResponse(200, ["success" => true, "message" => "Inquiry deleted."]);
        }

        adminApiResponse(400, ["success" => false, "message" => "Unsupported admin action."]);
    } catch (InvalidArgumentException $e) {
        adminApiResponse(422, ["success" => false, "message" => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log("Admin API POST error: " . $e->getMessage());
        adminApiResponse(500, ["success" => false, "message" => "An error occurred while saving changes."]);
    }
}

adminApiResponse(405, ["success" => false, "message" => "Method not allowed."]);
