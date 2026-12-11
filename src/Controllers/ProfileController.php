<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\User;
use PDO;
use Throwable;

class ProfileController extends Controller
{
    public function index(): void
    {
        Session::requireAuth("login.php");

        $userId = Session::userId();
        $userModel = new User();
        $user = $userId !== null ? $userModel->findById($userId) : null;

        if ($user === null) {
            $this->redirect("logout.php");
        }

        $status = $_GET["status"] ?? "";
        $message = "";
        $messageType = "";

        $statusMap = [
            "profile_updated" => ["Profile details updated successfully.", "success"],
            "password_updated" => ["Password changed successfully.", "success"],
            "empty" => ["Full name and username are required.", "danger"],
            "username_invalid" => ["Username must be 3–30 characters (letters, numbers, underscores only).", "danger"],
            "username_taken" => ["That username is already taken.", "danger"],
            "avatar_invalid" => ["Profile photo must be a JPG, PNG, or WEBP image under 2MB.", "danger"],
            "pw_empty" => ["Please fill in all password fields.", "danger"],
            "pw_current" => ["Your current password is incorrect.", "danger"],
            "pw_length" => ["New password must be at least 6 characters.", "danger"],
            "pw_match" => ["New passwords do not match.", "danger"],
            "failed" => ["Something went wrong. Please try again.", "danger"],
        ];

        if (isset($statusMap[$status])) {
            [$message, $messageType] = $statusMap[$status];
        }

        $createdAt = (string) ($user["created_at"] ?? "");
        $memberSince = $createdAt !== "" ? \formatUtcTimestamp($createdAt, "F j, Y") : "";

        $course = trim((string) ($user["course"] ?? ""));
        $yearLevel = trim((string) ($user["year_level"] ?? ""));
        $courseYearDisplay = implode(" · ", array_filter([$course, $yearLevel], static fn(string $v): bool => $v !== ""));

        $this->view("pages/profile", [
            "pageTitle" => "My Profile | IskoFinds",
            "currentPage" => "profile",
            "fullName" => (string) ($user["full_name"] ?? ""),
            "email" => (string) ($user["email"] ?? ""),
            "username" => (string) ($user["username"] ?? ""),
            "course" => $course,
            "yearLevel" => $yearLevel,
            "courseYear" => $courseYearDisplay,
            "contactInfo" => (string) ($user["contact_info"] ?? ""),
            "bio" => (string) ($user["bio"] ?? ""),
            "avatarPath" => (string) ($user["avatar_path"] ?? ""),
            "memberSince" => $memberSince,
            "message" => $message,
            "messageType" => $messageType,
        ]);
    }

    public function seller(): void
    {
        $viewerId = Session::userId() ?? 0;
        $viewerIsAdmin = Session::isAdmin();
        $userModel = new User();

        $sellerIdParam = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
        $usernameParam = trim((string) ($_GET["username"] ?? ""));

        $seller = null;
        if ($sellerIdParam !== false && $sellerIdParam !== null && $sellerIdParam > 0) {
            $seller = $userModel->findById((int) $sellerIdParam);
        } elseif ($usernameParam !== "") {
            $seller = $userModel->findByUsername($usernameParam);
        }

        $unavailableReason = "";
        if ($seller === null) {
            $unavailableReason = "This seller profile could not be found.";
        } else {
            $sellerUserId = (int) $seller["user_id"];
            if (!$viewerIsAdmin && $viewerId !== $sellerUserId && $userModel->isSuspended($sellerUserId)) {
                $seller = null;
                $unavailableReason = "This seller profile is currently unavailable.";
            } elseif ($viewerId > 0 && $viewerId !== $sellerUserId) {
                try {
                    $pdo = Database::getInstance()->getConnection();
                    $blkStmt = $pdo->prepare(
                        "SELECT 1
                         FROM chat_user_blocks
                         WHERE (blocker_user_id = :a1 AND blocked_user_id = :b1)
                            OR (blocker_user_id = :b2 AND blocked_user_id = :a2)
                         LIMIT 1"
                    );
                    $blkStmt->execute([
                        "a1" => $viewerId,
                        "b1" => $sellerUserId,
                        "b2" => $sellerUserId,
                        "a2" => $viewerId,
                    ]);
                    if ($blkStmt->fetchColumn() !== false) {
                        $seller = null;
                        $unavailableReason = "This seller profile is not available.";
                    }
                } catch (Throwable $e) {
                    error_log("Seller profile block check error: " . $e->getMessage());
                }
            }
        }

        if ($seller === null) {
            http_response_code(404);
            $this->view("pages/seller_profile", [
                "pageTitle" => "Seller Not Found | IskoFinds",
                "currentPage" => "listings",
                "sellerFound" => false,
                "unavailableReason" => $unavailableReason,
            ]);
            return;
        }

        $sellerUserId = (int) $seller["user_id"];
        $isOwnProfile = $viewerId > 0 && $viewerId === $sellerUserId;
        $fullName = trim((string) ($seller["full_name"] ?? "")) ?: (string) ($seller["username"] ?? "Student");
        $username = (string) ($seller["username"] ?? "");
        $course = trim((string) ($seller["course"] ?? ""));
        $yearLevel = trim((string) ($seller["year_level"] ?? ""));
        $courseYear = implode(" · ", array_filter([$course, $yearLevel], static fn(string $v): bool => $v !== ""));
        $contactInfo = trim((string) ($seller["contact_info"] ?? ""));
        $bio = trim((string) ($seller["bio"] ?? ""));
        $avatarPath = trim((string) ($seller["avatar_path"] ?? ""));
        $createdAt = (string) ($seller["created_at"] ?? "");
        $memberSince = $createdAt !== "" ? \formatUtcTimestamp($createdAt, "F j, Y") : "";

        $averageRating = null;
        $totalRatings = 0;
        $starBreakdown = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $reviews = [];
        $activeListingsCount = 0;
        $completedDealsCount = 0;

        try {
            $pdo = Database::getInstance()->getConnection();

            $sumStmt = $pdo->prepare(
                "SELECT AVG(rating) AS avg_rating, COUNT(*) AS rating_count
                 FROM marketplace_seller_ratings
                 WHERE seller_user_id = :sid"
            );
            $sumStmt->execute(["sid" => $sellerUserId]);
            $sumRow = $sumStmt->fetch(PDO::FETCH_ASSOC);
            if ($sumRow && (int) ($sumRow["rating_count"] ?? 0) > 0) {
                $totalRatings = (int) $sumRow["rating_count"];
                $averageRating = round((float) $sumRow["avg_rating"], 1);
            }

            $distStmt = $pdo->prepare(
                "SELECT rating, COUNT(*) AS cnt
                 FROM marketplace_seller_ratings
                 WHERE seller_user_id = :sid
                 GROUP BY rating"
            );
            $distStmt->execute(["sid" => $sellerUserId]);
            foreach ($distStmt->fetchAll(PDO::FETCH_ASSOC) as $dRow) {
                $star = (int) ($dRow["rating"] ?? 0);
                if (isset($starBreakdown[$star])) {
                    $starBreakdown[$star] = (int) $dRow["cnt"];
                }
            }

            $reviewBlockClause = $viewerId > 0
                ? " AND NOT EXISTS (
                        SELECT 1
                        FROM chat_user_blocks cb
                        WHERE (cb.blocker_user_id = :va AND cb.blocked_user_id = r.rater_user_id)
                           OR (cb.blocker_user_id = r.rater_user_id AND cb.blocked_user_id = :vb)
                    )"
                : "";
            $revStmt = $pdo->prepare(
                "SELECT r.rating, r.review_text, r.updated_at, u.full_name, u.username, u.avatar_path
                 FROM marketplace_seller_ratings r
                 INNER JOIN users u ON u.user_id = r.rater_user_id
                 WHERE r.seller_user_id = :sid{$reviewBlockClause}
                 ORDER BY r.updated_at DESC, r.rating_id DESC
                 LIMIT 25"
            );
            $revStmt->bindValue(":sid", $sellerUserId, PDO::PARAM_INT);
            if ($viewerId > 0) {
                $revStmt->bindValue(":va", $viewerId, PDO::PARAM_INT);
                $revStmt->bindValue(":vb", $viewerId, PDO::PARAM_INT);
            }
            $revStmt->execute();
            foreach ($revStmt->fetchAll(PDO::FETCH_ASSOC) as $rRow) {
                $reviews[] = [
                    "rating" => (int) $rRow["rating"],
                    "reviewText" => trim((string) ($rRow["review_text"] ?? "")),
                    "raterName" => (string) $rRow["full_name"],
                    "raterUsername" => (string) $rRow["username"],
                    "raterAvatar" => trim((string) ($rRow["avatar_path"] ?? "")),
                    "createdAt" => \formatUtcTimestamp((string) $rRow["updated_at"], "M j, Y"),
                ];
            }

            $cntStmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM marketplace_listings l
                 WHERE l.seller_user_id = :sid
                   AND l.approval_status = 'approved'
                   AND NOT EXISTS (
                       SELECT 1
                       FROM marketplace_transactions t
                       WHERE t.listing_id = l.listing_id
                         AND t.status = 'completed'
                         AND t.transaction_type IN ('Selling', 'Trading')
                   )"
            );
            $cntStmt->execute(["sid" => $sellerUserId]);
            $activeListingsCount = (int) $cntStmt->fetchColumn();

            $txStmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM marketplace_transactions
                 WHERE seller_user_id = :sid AND status = 'completed'"
            );
            $txStmt->execute(["sid" => $sellerUserId]);
            $completedDealsCount = (int) $txStmt->fetchColumn();
        } catch (Throwable $e) {
            error_log("Seller profile stats error: " . $e->getMessage());
        }

        $this->view("pages/seller_profile", [
            "pageTitle" => "{$fullName} (@{$username}) | IskoFinds",
            "currentPage" => "listings",
            "sellerFound" => true,
            "sellerId" => $sellerUserId,
            "fullName" => $fullName,
            "username" => $username,
            "course" => $course,
            "yearLevel" => $yearLevel,
            "courseYear" => $courseYear,
            "contactInfo" => $contactInfo,
            "bio" => $bio,
            "avatarPath" => $avatarPath,
            "memberSince" => $memberSince,
            "isOwnProfile" => $isOwnProfile,
            "isAuthenticated" => $viewerId > 0,
            "averageRating" => $averageRating,
            "totalRatings" => $totalRatings,
            "starBreakdown" => $starBreakdown,
            "reviews" => $reviews,
            "activeListingsCount" => $activeListingsCount,
            "completedDealsCount" => $completedDealsCount,
        ]);
    }
}
