<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use InvalidArgumentException;
use PDO;
use Throwable;

class AdminModel extends Model
{
    public const VALID_CATEGORIES = [
        "Books",
        "Uniforms",
        "Electronics",
        "School Supplies",
        "Others",
    ];

    public const VALID_CONDITIONS = [
        "New",
        "Like New",
        "Good",
        "Fair",
    ];

    public const VALID_TRANSACTION_TYPES = [
        "Selling",
        "Trading",
        "Renting",
        "Borrowing",
    ];

    public const VALID_TRANSACTION_STATUSES = [
        "pending",
        "accepted",
        "declined",
        "completed",
        "cancelled",
    ];

    public const VALID_APPROVAL_STATUSES = [
        "pending",
        "approved",
        "rejected",
    ];

    public const VALID_YEAR_LEVELS = [
        "1st Year",
        "2nd Year",
        "3rd Year",
        "4th Year",
        "5th Year",
        "Graduate",
    ];

    private const LOOKUP_TABLES = [
        "listing_categories" => "category_id",
        "listing_conditions" => "condition_id",
        "transaction_types" => "transaction_type_id",
    ];

    private function isPgsql(): bool
    {
        return Database::getInstance()->getDriver() === "pgsql";
    }

    private function adminCondition(bool $isAdmin): string
    {
        if ($this->isPgsql()) {
            return $isAdmin ? "is_admin = TRUE" : "is_admin = FALSE";
        }
        return $isAdmin ? "is_admin = 1" : "is_admin = 0";
    }

    public function getDashboardStats(): array
    {
        if ($this->isPgsql()) {
            $overview = $this->db()->query("SELECT * FROM vw_admin_dashboard_overview LIMIT 1")->fetch();
            $usersTotal = (int) ($overview["users_total"] ?? 0);
            $adminsTotal = (int) ($overview["admins_total"] ?? 0);

            $listingsTotal = (int) ($overview["listings_total"] ?? 0);
            $listingsApproved = (int) ($overview["listings_approved"] ?? 0);
            $listingsPending = (int) ($overview["listings_pending"] ?? 0);
            $listingsRejected = (int) ($overview["listings_rejected"] ?? 0);
            $listingsValue = (float) ($overview["listings_value"] ?? 0);

            $txTotal = (int) ($overview["tx_total"] ?? 0);
            $txPending = (int) ($overview["tx_pending"] ?? 0);
            $txAccepted = (int) ($overview["tx_accepted"] ?? 0);
            $txDeclined = (int) ($overview["tx_declined"] ?? 0);
            $txCompleted = (int) ($overview["tx_completed"] ?? 0);
            $txCancelled = (int) ($overview["tx_cancelled"] ?? 0);
            $txVolume = (float) ($overview["tx_volume"] ?? 0);

            $pendingReports = (int) ($overview["pending_reports"] ?? 0);
            $pendingChatFlags = (int) ($overview["pending_chat_flags"] ?? 0);
        } else {
            $usersTotal = (int) $this->scalar("SELECT COUNT(*) FROM users");
            $adminsTotal = (int) $this->scalar("SELECT COUNT(*) FROM users WHERE " . $this->adminCondition(true));

            $listingsTotal = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_listings");
            $listingsApproved = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_listings WHERE approval_status = 'approved'");
            $listingsPending = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_listings WHERE approval_status = 'pending'");
            $listingsRejected = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_listings WHERE approval_status = 'rejected'");
            $listingsValue = (float) $this->scalar("SELECT COALESCE(SUM(price), 0) FROM marketplace_listings WHERE approval_status = 'approved'");

            $txTotal = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_transactions");
            $txPending = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'pending'");
            $txAccepted = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'accepted'");
            $txDeclined = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'declined'");
            $txCompleted = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'completed'");
            $txCancelled = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'cancelled'");
            $txVolume = (float) $this->scalar(
                "SELECT COALESCE(SUM(price_snapshot), 0) FROM marketplace_transactions WHERE status = 'completed'"
            );

            $pendingReports = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_reports WHERE status = 'pending'");
            $pendingChatFlags = (int) $this->scalar("SELECT COUNT(*) FROM chat_flagged_messages WHERE status = 'pending'");
        }
        $inquiriesTotal = (int) $this->scalar("SELECT COUNT(*) FROM inquiries");

        $forumTotal = (int) $this->scalar("SELECT COUNT(*) FROM forum_posts");
        $forumApproved = (int) $this->scalar("SELECT COUNT(*) FROM forum_posts WHERE approval_status = 'approved'");
        $forumPending = (int) $this->scalar("SELECT COUNT(*) FROM forum_posts WHERE approval_status = 'pending'");
        $forumRejected = (int) $this->scalar("SELECT COUNT(*) FROM forum_posts WHERE approval_status = 'rejected'");

        return [
            "users" => [
                "total" => $usersTotal,
                "admins" => $adminsTotal,
                "students" => max(0, $usersTotal - $adminsTotal),
            ],
            "listings" => [
                "total" => $listingsTotal,
                "approved" => $listingsApproved,
                "pending" => $listingsPending,
                "rejected" => $listingsRejected,
                "total_value" => round($listingsValue, 2),
            ],
            "forum_posts" => [
                "total" => $forumTotal,
                "approved" => $forumApproved,
                "pending" => $forumPending,
                "rejected" => $forumRejected,
            ],
            "transactions" => [
                "total" => $txTotal,
                "pending" => $txPending,
                "accepted" => $txAccepted,
                "declined" => $txDeclined,
                "completed" => $txCompleted,
                "cancelled" => $txCancelled,
                "completed_volume" => round($txVolume, 2),
            ],
            "moderation" => [
                "pending_reports" => $pendingReports,
                "pending_chat_flags" => $pendingChatFlags,
            ],
            "inquiries" => [
                "total" => $inquiriesTotal,
            ],
            "categories" => $this->getCategoriesSummary(),
        ];
    }

    public function getRecentActivity(): array
    {
        $pdo = $this->db();

        $recentListings = $pdo->query(
            "SELECT l.listing_id, l.name, l.price, l.approval_status,
                    c.name AS category, tt.name AS transaction_type, l.created_at,
                    u.full_name AS seller_name, u.username AS seller_username
             FROM marketplace_listings l
             INNER JOIN users u ON u.user_id = l.seller_user_id
             INNER JOIN listing_categories c ON c.category_id = l.category_id
             INNER JOIN transaction_types tt ON tt.transaction_type_id = l.transaction_type_id
             ORDER BY l.created_at DESC, l.listing_id DESC
             LIMIT 5"
        )->fetchAll() ?: [];

        $recentTransactions = $pdo->query(
            "SELECT transaction_id, listing_name_snapshot, transaction_type, price_snapshot,
                    buyer_username_snapshot, seller_username_snapshot, status, created_at
             FROM marketplace_transactions
             ORDER BY created_at DESC, transaction_id DESC
             LIMIT 5"
        )->fetchAll() ?: [];

        $recentUsers = $pdo->query(
            "SELECT user_id, full_name, email, username, is_admin, created_at
             FROM users
             ORDER BY created_at DESC, user_id DESC
             LIMIT 5"
        )->fetchAll() ?: [];

        return [
            "listings" => $recentListings,
            "transactions" => $recentTransactions,
            "users" => $recentUsers,
        ];
    }

    public function listUsers(string $search = "", string $role = "all", int $page = 1, int $perPage = 12): array
    {
        $pdo = $this->db();
        $where = [];
        $params = [];

        if ($search !== "") {
            $q = "%" . strtolower($search) . "%";
            $where[] = "(LOWER(full_name) LIKE :q1 OR LOWER(email) LIKE :q2 OR LOWER(username) LIKE :q3)";
            $params[":q1"] = $q;
            $params[":q2"] = $q;
            $params[":q3"] = $q;
        }

        if ($role === "admin") {
            $where[] = $this->adminCondition(true);
        } elseif ($role === "student") {
            $where[] = $this->adminCondition(false);
        }

        $whereSql = $where ? " WHERE " . implode(" AND ", $where) : "";

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM users" . $whereSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        [$page, $totalPages, $offset] = $this->paginate($total, $page, $perPage);

        $sql = "SELECT user_id, full_name, email, username, course, year_level, contact_info, is_admin, created_at
                FROM users" . $whereSql . "
                ORDER BY created_at DESC, user_id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue(":limit", $perPage, PDO::PARAM_INT);
        $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll() ?: [];
        foreach ($items as &$item) {
            $item["is_admin"] = $this->toBool($item["is_admin"] ?? false);
            $item["course"] = (string) ($item["course"] ?? "");
            $item["year_level"] = (string) ($item["year_level"] ?? "");
            $item["course_year"] = $this->formatCourseYear($item["course"], $item["year_level"]);
        }
        unset($item);

        return [
            "items" => $items,
            "total" => $total,
            "page" => $page,
            "per_page" => $perPage,
            "total_pages" => $totalPages,
        ];
    }

    public function getAllUsersBrief(): array
    {
        $stmt = $this->db()->query(
            "SELECT user_id, full_name, username, email
             FROM users
             ORDER BY full_name ASC, user_id ASC"
        );
        return $stmt->fetchAll() ?: [];
    }

    public function userExistsByEmailOrUsername(string $email, string $username, ?int $excludeUserId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM users WHERE (LOWER(email) = :email OR LOWER(username) = :username)";
        $params = [
            ":email" => strtolower($email),
            ":username" => strtolower($username),
        ];
        if ($excludeUserId !== null) {
            $sql .= " AND user_id <> :exclude_id";
            $params[":exclude_id"] = $excludeUserId;
        }
        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function createUser(array $data): int
    {
        $pdo = $this->db();
        $isPgsql = $this->isPgsql();
        $returning = $isPgsql ? " RETURNING user_id" : "";
        [$course, $yearLevel] = $this->extractCourseAndYearLevel($data);

        $stmt = $pdo->prepare(
            "INSERT INTO users (full_name, email, username, password, course, year_level, contact_info, is_admin)
             VALUES (:full_name, :email, :username, :password, :course, :year_level, :contact_info, :is_admin){$returning}"
        );
        $stmt->bindValue(":full_name", $data["full_name"], PDO::PARAM_STR);
        $stmt->bindValue(":email", strtolower($data["email"]), PDO::PARAM_STR);
        $stmt->bindValue(":username", $data["username"], PDO::PARAM_STR);
        $stmt->bindValue(":password", password_hash($data["password"], PASSWORD_DEFAULT), PDO::PARAM_STR);
        $stmt->bindValue(":course", $course);
        $stmt->bindValue(":year_level", $yearLevel);
        $stmt->bindValue(":contact_info", ($data["contact_info"] ?? "") !== "" ? $data["contact_info"] : null);
        if ($isPgsql) {
            $stmt->bindValue(":is_admin", !empty($data["is_admin"]), PDO::PARAM_BOOL);
        } else {
            $stmt->bindValue(":is_admin", !empty($data["is_admin"]) ? 1 : 0, PDO::PARAM_INT);
        }
        $stmt->execute();

        if ($isPgsql) {
            return (int) $stmt->fetchColumn();
        }
        return (int) $pdo->lastInsertId();
    }

    public function updateUser(int $userId, array $data): bool
    {
        $pdo = $this->db();
        $isPgsql = $this->isPgsql();
        [$course, $yearLevel] = $this->extractCourseAndYearLevel($data);
        $fields = [
            "full_name = :full_name",
            "email = :email",
            "username = :username",
            "course = :course",
            "year_level = :year_level",
            "contact_info = :contact_info",
            "is_admin = :is_admin",
        ];

        $hasPassword = isset($data["password"]) && $data["password"] !== "";
        if ($hasPassword) {
            $fields[] = "password = :password";
        }

        $sql = "UPDATE users SET " . implode(", ", $fields) . " WHERE user_id = :user_id";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(":full_name", $data["full_name"], PDO::PARAM_STR);
        $stmt->bindValue(":email", strtolower($data["email"]), PDO::PARAM_STR);
        $stmt->bindValue(":username", $data["username"], PDO::PARAM_STR);
        $stmt->bindValue(":course", $course);
        $stmt->bindValue(":year_level", $yearLevel);
        $stmt->bindValue(":contact_info", ($data["contact_info"] ?? "") !== "" ? $data["contact_info"] : null);
        if ($isPgsql) {
            $stmt->bindValue(":is_admin", !empty($data["is_admin"]), PDO::PARAM_BOOL);
        } else {
            $stmt->bindValue(":is_admin", !empty($data["is_admin"]) ? 1 : 0, PDO::PARAM_INT);
        }
        if ($hasPassword) {
            $stmt->bindValue(":password", password_hash($data["password"], PASSWORD_DEFAULT), PDO::PARAM_STR);
        }
        $stmt->bindValue(":user_id", $userId, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function deleteUser(int $userId): bool
    {
        $stmt = $this->db()->prepare("DELETE FROM users WHERE user_id = :user_id");
        $stmt->bindValue(":user_id", $userId, PDO::PARAM_INT);
        return $stmt->execute() && $stmt->rowCount() > 0;
    }

    public function listListings(
        string $search = "",
        string $category = "all",
        string $txType = "all",
        int $page = 1,
        int $perPage = 12,
        string $approvalStatus = "all"
    ): array {
        $pdo = $this->db();
        $where = [];
        $params = [];

        if ($search !== "") {
            $q = "%" . strtolower($search) . "%";
            $where[] = "(LOWER(l.name) LIKE :q1 OR LOWER(l.description) LIKE :q2 OR LOWER(u.full_name) LIKE :q3 OR LOWER(u.username) LIKE :q4)";
            $params[":q1"] = $q;
            $params[":q2"] = $q;
            $params[":q3"] = $q;
            $params[":q4"] = $q;
        }
        if ($category !== "all" && $category !== "") {
            $where[] = "c.name = :category";
            $params[":category"] = $category;
        }
        if ($txType !== "all" && $txType !== "") {
            $where[] = "tt.name = :tx_type";
            $params[":tx_type"] = $txType;
        }
        if ($approvalStatus !== "all" && in_array($approvalStatus, self::VALID_APPROVAL_STATUSES, true)) {
            $where[] = "l.approval_status = :approval_status";
            $params[":approval_status"] = $approvalStatus;
        }

        $whereSql = $where ? " WHERE " . implode(" AND ", $where) : "";
        $fromSql = " FROM marketplace_listings l
                     INNER JOIN users u ON u.user_id = l.seller_user_id
                     INNER JOIN listing_categories c ON c.category_id = l.category_id
                     INNER JOIN listing_conditions cond ON cond.condition_id = l.condition_id
                     INNER JOIN transaction_types tt ON tt.transaction_type_id = l.transaction_type_id
                     LEFT JOIN users reviewer ON reviewer.user_id = l.reviewed_by_user_id";

        $countStmt = $pdo->prepare("SELECT COUNT(*)" . $fromSql . $whereSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        [$page, $totalPages, $offset] = $this->paginate($total, $page, $perPage);

        $sql = "SELECT l.listing_id, l.seller_user_id, l.name, l.price,
                       tt.name AS transaction_type, c.name AS category,
                       cond.name AS item_condition, l.description,
                       l.approval_status, l.approval_note, l.reviewed_at,
                       reviewer.username AS reviewer_username,
                       COALESCE(
                           (SELECT i.image_path
                            FROM marketplace_listing_images i
                            WHERE i.listing_id = l.listing_id
                            ORDER BY i.sort_order ASC, i.image_id ASC
                            LIMIT 1),
                           'images/no-image.jpg'
                       ) AS image_path,
                       l.created_at,
                       u.full_name AS seller_name, u.username AS seller_username, u.email AS seller_email"
            . $fromSql . $whereSql . "
                ORDER BY l.created_at DESC, l.listing_id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue(":limit", $perPage, PDO::PARAM_INT);
        $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll() ?: [];
        $imagesMap = [];
        $listingIds = array_map(static fn(array $r): int => (int) $r["listing_id"], $items);
        if ($listingIds !== []) {
            $placeholders = implode(",", array_fill(0, count($listingIds), "?"));
            $imgStmt = $pdo->prepare(
                "SELECT listing_id, image_path
                 FROM marketplace_listing_images
                 WHERE listing_id IN ({$placeholders})
                 ORDER BY sort_order ASC, image_id ASC"
            );
            $imgStmt->execute($listingIds);
            foreach ($imgStmt->fetchAll() ?: [] as $imgRow) {
                $lid = (int) $imgRow["listing_id"];
                $imagesMap[$lid][] = (string) $imgRow["image_path"];
            }
        }

        foreach ($items as &$item) {
            $lid = (int) $item["listing_id"];
            $gallery = $imagesMap[$lid] ?? [];
            if ($gallery === []) {
                $gallery = [(string) ($item["image_path"] ?: "images/no-image.jpg")];
            }
            $item["images"] = $gallery;
            $item["approval_status"] = (string) ($item["approval_status"] ?? "approved");
            $item["approval_note"] = $item["approval_note"] !== null ? (string) $item["approval_note"] : "";
            $item["created_at_formatted"] = !empty($item["created_at"])
                ? \formatUtcTimestamp((string) $item["created_at"], "M j, Y · g:i A")
                : "";
            $item["reviewed_at_formatted"] = !empty($item["reviewed_at"])
                ? \formatUtcTimestamp((string) $item["reviewed_at"], "M j, Y · g:i A")
                : "";
        }
        unset($item);

        return [
            "items" => $items,
            "total" => $total,
            "page" => $page,
            "per_page" => $perPage,
            "total_pages" => $totalPages,
        ];
    }

    public function reviewListingApproval(
        int $listingId,
        string $decision,
        int $adminUserId,
        string $note = ""
    ): ?array {
        if (!in_array($decision, ["approved", "rejected"], true)) {
            throw new InvalidArgumentException("Invalid approval decision.");
        }

        $pdo = $this->db();
        $lookup = $pdo->prepare(
            "SELECT l.listing_id, l.name, l.seller_user_id, l.approval_status,
                    u.full_name AS seller_name, u.username AS seller_username, u.email AS seller_email
             FROM marketplace_listings l
             INNER JOIN users u ON u.user_id = l.seller_user_id
             WHERE l.listing_id = :listing_id
             LIMIT 1"
        );
        $lookup->bindValue(":listing_id", $listingId, PDO::PARAM_INT);
        $lookup->execute();
        $listing = $lookup->fetch();
        if (!$listing) {
            return null;
        }

        $cleanNote = trim($note);
        if (mb_strlen($cleanNote, "UTF-8") > 500) {
            $cleanNote = mb_substr($cleanNote, 0, 500, "UTF-8");
        }

        if ($this->isPgsql()) {
            $stmt = $pdo->prepare(
                "CALL sp_review_marketplace_listing(:listing_id, :reviewed_by_user_id, :approval_status, :approval_note)"
            );
            $stmt->bindValue(":listing_id", $listingId, PDO::PARAM_INT);
            $stmt->bindValue(":reviewed_by_user_id", $adminUserId, PDO::PARAM_INT);
            $stmt->bindValue(":approval_status", $decision, PDO::PARAM_STR);
            $stmt->bindValue(":approval_note", $cleanNote !== "" ? $cleanNote : null, $cleanNote !== "" ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->execute();
        } else {
            $stmt = $pdo->prepare(
                "UPDATE marketplace_listings
                 SET approval_status = :approval_status,
                     approval_note = :approval_note,
                     reviewed_by_user_id = :reviewed_by_user_id,
                     reviewed_at = CURRENT_TIMESTAMP
                 WHERE listing_id = :listing_id"
            );
            $stmt->bindValue(":approval_status", $decision, PDO::PARAM_STR);
            $stmt->bindValue(":approval_note", $cleanNote !== "" ? $cleanNote : null, $cleanNote !== "" ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(":reviewed_by_user_id", $adminUserId, PDO::PARAM_INT);
            $stmt->bindValue(":listing_id", $listingId, PDO::PARAM_INT);
            $stmt->execute();
        }

        $listing["approval_status"] = $decision;
        $listing["approval_note"] = $cleanNote;
        return $listing;
    }

    public function createListing(array $data): int
    {
        $pdo = $this->db();
        $isPgsql = $this->isPgsql();
        $returning = $isPgsql ? " RETURNING listing_id" : "";

        $categoryId = $this->resolveLookupId("listing_categories", "category_id", (string) $data["category"]);
        $conditionId = $this->resolveLookupId("listing_conditions", "condition_id", (string) $data["item_condition"]);
        $txTypeId = $this->resolveLookupId("transaction_types", "transaction_type_id", (string) $data["transaction_type"]);
        if ($categoryId === null || $conditionId === null || $txTypeId === null) {
            throw new InvalidArgumentException("Invalid category, condition, or transaction type.");
        }

        $approvalStatus = (string) ($data["approval_status"] ?? "approved");
        if (!in_array($approvalStatus, self::VALID_APPROVAL_STATUSES, true)) {
            $approvalStatus = "approved";
        }
        $approvalNote = trim((string) ($data["approval_note"] ?? ""));
        if (mb_strlen($approvalNote, "UTF-8") > 500) {
            $approvalNote = mb_substr($approvalNote, 0, 500, "UTF-8");
        }
        $reviewerId = isset($data["reviewed_by_user_id"]) ? (int) $data["reviewed_by_user_id"] : null;

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO marketplace_listings
                    (seller_user_id, name, price, transaction_type_id, category_id, condition_id, description,
                     approval_status, approval_note, reviewed_by_user_id, reviewed_at)
                 VALUES
                    (:seller_user_id, :name, :price, :transaction_type_id, :category_id, :condition_id, :description,
                     :approval_status, :approval_note, :reviewed_by_user_id, " . ($approvalStatus === "pending" ? "NULL" : "CURRENT_TIMESTAMP") . "){$returning}"
            );
            $stmt->bindValue(":seller_user_id", (int) $data["seller_user_id"], PDO::PARAM_INT);
            $stmt->bindValue(":name", $data["name"], PDO::PARAM_STR);
            $stmt->bindValue(":price", (float) $data["price"]);
            $stmt->bindValue(":transaction_type_id", $txTypeId, PDO::PARAM_INT);
            $stmt->bindValue(":category_id", $categoryId, PDO::PARAM_INT);
            $stmt->bindValue(":condition_id", $conditionId, PDO::PARAM_INT);
            $stmt->bindValue(":description", $data["description"], PDO::PARAM_STR);
            $stmt->bindValue(":approval_status", $approvalStatus, PDO::PARAM_STR);
            $stmt->bindValue(":approval_note", $approvalNote !== "" ? $approvalNote : null, $approvalNote !== "" ? PDO::PARAM_STR : PDO::PARAM_NULL);
            if ($approvalStatus === "pending" || $reviewerId === null || $reviewerId < 1) {
                $stmt->bindValue(":reviewed_by_user_id", null, PDO::PARAM_NULL);
            } else {
                $stmt->bindValue(":reviewed_by_user_id", $reviewerId, PDO::PARAM_INT);
            }
            $stmt->execute();

            $listingId = $isPgsql ? (int) $stmt->fetchColumn() : (int) $pdo->lastInsertId();

            $imagePath = trim((string) ($data["image_path"] ?? ""));
            if ($listingId > 0 && $imagePath !== "") {
                $imgStmt = $pdo->prepare(
                    "INSERT INTO marketplace_listing_images (listing_id, image_path, sort_order)
                     VALUES (:listing_id, :image_path, 0)"
                );
                $imgStmt->bindValue(":listing_id", $listingId, PDO::PARAM_INT);
                $imgStmt->bindValue(":image_path", $imagePath, PDO::PARAM_STR);
                $imgStmt->execute();
            }

            $pdo->commit();
            return $listingId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateListing(int $listingId, array $data): bool
    {
        $pdo = $this->db();

        $categoryId = $this->resolveLookupId("listing_categories", "category_id", (string) $data["category"]);
        $conditionId = $this->resolveLookupId("listing_conditions", "condition_id", (string) $data["item_condition"]);
        $txTypeId = $this->resolveLookupId("transaction_types", "transaction_type_id", (string) $data["transaction_type"]);
        if ($categoryId === null || $conditionId === null || $txTypeId === null) {
            throw new InvalidArgumentException("Invalid category, condition, or transaction type.");
        }

        $hasApproval = isset($data["approval_status"]) && in_array((string) $data["approval_status"], self::VALID_APPROVAL_STATUSES, true);
        $approvalStatus = $hasApproval ? (string) $data["approval_status"] : null;
        $approvalNote = array_key_exists("approval_note", $data) ? trim((string) ($data["approval_note"] ?? "")) : null;
        if ($approvalNote !== null && mb_strlen($approvalNote, "UTF-8") > 500) {
            $approvalNote = mb_substr($approvalNote, 0, 500, "UTF-8");
        }
        $reviewerId = isset($data["reviewed_by_user_id"]) ? (int) $data["reviewed_by_user_id"] : null;

        $pdo->beginTransaction();
        try {
            $approvalSql = "";
            if ($hasApproval) {
                $approvalSql = ", approval_status = :approval_status,
                     approval_note = :approval_note,
                     reviewed_by_user_id = :reviewed_by_user_id,
                     reviewed_at = " . ($approvalStatus === "pending" ? "NULL" : "CURRENT_TIMESTAMP");
            }

            $stmt = $pdo->prepare(
                "UPDATE marketplace_listings
                 SET seller_user_id = :seller_user_id,
                     name = :name,
                     price = :price,
                     transaction_type_id = :transaction_type_id,
                     category_id = :category_id,
                     condition_id = :condition_id,
                     description = :description{$approvalSql}
                 WHERE listing_id = :listing_id"
            );
            $stmt->bindValue(":seller_user_id", (int) $data["seller_user_id"], PDO::PARAM_INT);
            $stmt->bindValue(":name", $data["name"], PDO::PARAM_STR);
            $stmt->bindValue(":price", (float) $data["price"]);
            $stmt->bindValue(":transaction_type_id", $txTypeId, PDO::PARAM_INT);
            $stmt->bindValue(":category_id", $categoryId, PDO::PARAM_INT);
            $stmt->bindValue(":condition_id", $conditionId, PDO::PARAM_INT);
            $stmt->bindValue(":description", $data["description"], PDO::PARAM_STR);
            if ($hasApproval) {
                $stmt->bindValue(":approval_status", $approvalStatus, PDO::PARAM_STR);
                $noteVal = $approvalNote !== null && $approvalNote !== "" ? $approvalNote : null;
                $stmt->bindValue(":approval_note", $noteVal, $noteVal !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
                if ($approvalStatus === "pending" || $reviewerId === null || $reviewerId < 1) {
                    $stmt->bindValue(":reviewed_by_user_id", null, PDO::PARAM_NULL);
                } else {
                    $stmt->bindValue(":reviewed_by_user_id", $reviewerId, PDO::PARAM_INT);
                }
            }
            $stmt->bindValue(":listing_id", $listingId, PDO::PARAM_INT);
            $ok = $stmt->execute();

            $imagePath = trim((string) ($data["image_path"] ?? ""));
            if ($ok && $imagePath !== "") {
                $findImg = $pdo->prepare(
                    "SELECT image_id
                     FROM marketplace_listing_images
                     WHERE listing_id = :listing_id
                     ORDER BY sort_order ASC, image_id ASC
                     LIMIT 1"
                );
                $findImg->bindValue(":listing_id", $listingId, PDO::PARAM_INT);
                $findImg->execute();
                $primaryImageId = $findImg->fetchColumn();

                if ($primaryImageId !== false && $primaryImageId !== null) {
                    $updImg = $pdo->prepare(
                        "UPDATE marketplace_listing_images
                         SET image_path = :image_path
                         WHERE image_id = :image_id"
                    );
                    $updImg->bindValue(":image_path", $imagePath, PDO::PARAM_STR);
                    $updImg->bindValue(":image_id", (int) $primaryImageId, PDO::PARAM_INT);
                    $updImg->execute();
                } else {
                    $insImg = $pdo->prepare(
                        "INSERT INTO marketplace_listing_images (listing_id, image_path, sort_order)
                         VALUES (:listing_id, :image_path, 0)"
                    );
                    $insImg->bindValue(":listing_id", $listingId, PDO::PARAM_INT);
                    $insImg->bindValue(":image_path", $imagePath, PDO::PARAM_STR);
                    $insImg->execute();
                }
            }

            $pdo->commit();
            return $ok;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteListing(int $listingId): bool
    {
        $stmt = $this->db()->prepare("DELETE FROM marketplace_listings WHERE listing_id = :listing_id");
        $stmt->bindValue(":listing_id", $listingId, PDO::PARAM_INT);
        return $stmt->execute() && $stmt->rowCount() > 0;
    }

    public function listForumPosts(
        string $search = "",
        string $category = "all",
        string $approvalStatus = "all",
        int $page = 1,
        int $perPage = 12
    ): array {
        $pdo = $this->db();
        $where = [];
        $params = [];

        if ($search !== "") {
            $q = "%" . strtolower($search) . "%";
            $where[] = "(LOWER(fp.title) LIKE :q1 OR LOWER(fp.body) LIKE :q2 OR LOWER(u.full_name) LIKE :q3 OR LOWER(u.username) LIKE :q4)";
            $params[":q1"] = $q;
            $params[":q2"] = $q;
            $params[":q3"] = $q;
            $params[":q4"] = $q;
        }
        if ($category !== "all" && $category !== "") {
            $where[] = "c.name = :category";
            $params[":category"] = $category;
        }
        if ($approvalStatus !== "all" && in_array($approvalStatus, self::VALID_APPROVAL_STATUSES, true)) {
            $where[] = "fp.approval_status = :approval_status";
            $params[":approval_status"] = $approvalStatus;
        }

        $whereSql = $where ? " WHERE " . implode(" AND ", $where) : "";
        $fromSql = " FROM forum_posts fp
                     INNER JOIN users u ON u.user_id = fp.author_user_id
                     INNER JOIN listing_categories c ON c.category_id = fp.category_id
                     INNER JOIN transaction_types tt ON tt.transaction_type_id = fp.transaction_type_id
                     LEFT JOIN users reviewer ON reviewer.user_id = fp.reviewed_by_user_id";

        $countStmt = $pdo->prepare("SELECT COUNT(*)" . $fromSql . $whereSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        [$page, $totalPages, $offset] = $this->paginate($total, $page, $perPage);

        $sql = "SELECT fp.post_id, fp.author_user_id, fp.title, fp.body, fp.budget, fp.status,
                       fp.approval_status, fp.approval_note, fp.reviewed_at, fp.created_at,
                       c.name AS category, tt.name AS transaction_type,
                       u.full_name AS author_name, u.username AS author_username, u.email AS author_email,
                       reviewer.username AS reviewer_username,
                       (SELECT COUNT(*) FROM forum_comments fc WHERE fc.post_id = fp.post_id) AS comment_count"
            . $fromSql . $whereSql . "
                ORDER BY fp.created_at DESC, fp.post_id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue(":limit", $perPage, PDO::PARAM_INT);
        $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll() ?: [];
        foreach ($items as &$item) {
            $item["approval_status"] = (string) ($item["approval_status"] ?? "approved");
            $item["approval_note"] = $item["approval_note"] !== null ? (string) $item["approval_note"] : "";
            $item["budget"] = $item["budget"] !== null ? (float) $item["budget"] : null;
            $item["comment_count"] = (int) ($item["comment_count"] ?? 0);
            $item["created_at_formatted"] = !empty($item["created_at"])
                ? \formatUtcTimestamp((string) $item["created_at"], "M j, Y · g:i A")
                : "";
            $item["reviewed_at_formatted"] = !empty($item["reviewed_at"])
                ? \formatUtcTimestamp((string) $item["reviewed_at"], "M j, Y · g:i A")
                : "";
        }
        unset($item);

        return [
            "items" => $items,
            "total" => $total,
            "page" => $page,
            "per_page" => $perPage,
            "total_pages" => $totalPages,
        ];
    }

    public function reviewForumPostApproval(
        int $postId,
        string $decision,
        int $adminUserId,
        string $note = ""
    ): ?array {
        if (!in_array($decision, ["approved", "rejected"], true)) {
            throw new InvalidArgumentException("Invalid approval decision.");
        }

        $pdo = $this->db();
        $lookup = $pdo->prepare(
            "SELECT fp.post_id, fp.title, fp.author_user_id, fp.approval_status,
                    u.full_name AS author_name, u.username AS author_username, u.email AS author_email
             FROM forum_posts fp
             INNER JOIN users u ON u.user_id = fp.author_user_id
             WHERE fp.post_id = :post_id
             LIMIT 1"
        );
        $lookup->bindValue(":post_id", $postId, PDO::PARAM_INT);
        $lookup->execute();
        $post = $lookup->fetch();
        if (!$post) {
            return null;
        }

        $cleanNote = trim($note);
        if (mb_strlen($cleanNote, "UTF-8") > 500) {
            $cleanNote = mb_substr($cleanNote, 0, 500, "UTF-8");
        }

        $stmt = $pdo->prepare(
            "UPDATE forum_posts
             SET approval_status = :approval_status,
                 approval_note = :approval_note,
                 reviewed_by_user_id = :reviewed_by_user_id,
                 reviewed_at = CURRENT_TIMESTAMP
             WHERE post_id = :post_id"
        );
        $stmt->bindValue(":approval_status", $decision, PDO::PARAM_STR);
        $stmt->bindValue(":approval_note", $cleanNote !== "" ? $cleanNote : null, $cleanNote !== "" ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(":reviewed_by_user_id", $adminUserId, PDO::PARAM_INT);
        $stmt->bindValue(":post_id", $postId, PDO::PARAM_INT);
        $stmt->execute();

        $post["approval_status"] = $decision;
        $post["approval_note"] = $cleanNote;
        return $post;
    }

    public function deleteForumPost(int $postId): bool
    {
        $stmt = $this->db()->prepare("DELETE FROM forum_posts WHERE post_id = :post_id");
        $stmt->bindValue(":post_id", $postId, PDO::PARAM_INT);
        return $stmt->execute() && $stmt->rowCount() > 0;
    }

    public function getCategoriesSummary(): array
    {
        try {
            $rows = $this->db()->query(
                "SELECT c.name AS category,
                        COUNT(l.listing_id) AS listing_count,
                        COALESCE(AVG(l.price), 0) AS avg_price,
                        COALESCE(SUM(l.price), 0) AS total_value
                 FROM listing_categories c
                 LEFT JOIN marketplace_listings l ON l.category_id = c.category_id
                 GROUP BY c.category_id, c.name
                 ORDER BY listing_count DESC, c.name ASC"
            )->fetchAll() ?: [];

            $byCategory = [];
            foreach ($rows as $row) {
                $byCategory[$row["category"]] = [
                    "category" => $row["category"],
                    "listing_count" => (int) $row["listing_count"],
                    "avg_price" => round((float) $row["avg_price"], 2),
                    "total_value" => round((float) $row["total_value"], 2),
                ];
            }

            foreach (self::VALID_CATEGORIES as $defaultCategory) {
                if (!isset($byCategory[$defaultCategory])) {
                    $byCategory[$defaultCategory] = [
                        "category" => $defaultCategory,
                        "listing_count" => 0,
                        "avg_price" => 0.0,
                        "total_value" => 0.0,
                    ];
                }
            }

            return array_values($byCategory);
        } catch (Throwable $e) {
            error_log("Admin categories summary error: " . $e->getMessage());
            return [];
        }
    }

    public function reassignCategory(string $fromCategory, string $toCategory): int
    {
        $fromId = $this->resolveLookupId("listing_categories", "category_id", $fromCategory);
        $toId = $this->resolveLookupId("listing_categories", "category_id", $toCategory);
        if ($fromId === null || $toId === null) {
            throw new InvalidArgumentException("Invalid category selection.");
        }

        $stmt = $this->db()->prepare(
            "UPDATE marketplace_listings SET category_id = :to_id WHERE category_id = :from_id"
        );
        $stmt->execute([
            ":to_id" => $toId,
            ":from_id" => $fromId,
        ]);
        return $stmt->rowCount();
    }

    public function listTransactions(string $search = "", string $status = "all", int $page = 1, int $perPage = 12): array
    {
        $pdo = $this->db();
        $where = [];
        $params = [];

        if ($search !== "") {
            $q = "%" . strtolower($search) . "%";
            $where[] = "(LOWER(listing_name_snapshot) LIKE :q1 OR LOWER(buyer_name_snapshot) LIKE :q2 OR LOWER(buyer_username_snapshot) LIKE :q3 OR LOWER(seller_name_snapshot) LIKE :q4 OR LOWER(seller_username_snapshot) LIKE :q5)";
            $params[":q1"] = $q;
            $params[":q2"] = $q;
            $params[":q3"] = $q;
            $params[":q4"] = $q;
            $params[":q5"] = $q;
        }
        if ($status !== "all" && $status !== "") {
            $where[] = "status = :status";
            $params[":status"] = $status;
        }

        $whereSql = $where ? " WHERE " . implode(" AND ", $where) : "";

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM marketplace_transactions" . $whereSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        [$page, $totalPages, $offset] = $this->paginate($total, $page, $perPage);

        $sql = "SELECT transaction_id, listing_id, listing_name_snapshot, listing_image_snapshot,
                       transaction_type, price_snapshot, buyer_user_id, buyer_name_snapshot,
                       buyer_username_snapshot, seller_user_id, seller_name_snapshot,
                       seller_username_snapshot, status, created_at, accepted_at, completed_at
                FROM marketplace_transactions" . $whereSql . "
                ORDER BY created_at DESC, transaction_id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue(":limit", $perPage, PDO::PARAM_INT);
        $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            "items" => $stmt->fetchAll() ?: [],
            "total" => $total,
            "page" => $page,
            "per_page" => $perPage,
            "total_pages" => $totalPages,
        ];
    }

    public function updateTransactionStatus(int $transactionId, string $status): bool
    {
        $pdo = $this->db();
        $acceptedSql = $status === "accepted" ? ", accepted_at = COALESCE(accepted_at, CURRENT_TIMESTAMP)" : "";
        $completedSql = $status === "completed" ? ", completed_at = COALESCE(completed_at, CURRENT_TIMESTAMP)" : "";

        $stmt = $pdo->prepare(
            "UPDATE marketplace_transactions
             SET status = :status{$acceptedSql}{$completedSql},
                 updated_at = CURRENT_TIMESTAMP
             WHERE transaction_id = :transaction_id"
        );
        $stmt->bindValue(":status", $status, PDO::PARAM_STR);
        $stmt->bindValue(":transaction_id", $transactionId, PDO::PARAM_INT);
        return $stmt->execute() && $stmt->rowCount() > 0;
    }

    public function deleteTransaction(int $transactionId): bool
    {
        $stmt = $this->db()->prepare("DELETE FROM marketplace_transactions WHERE transaction_id = :transaction_id");
        $stmt->bindValue(":transaction_id", $transactionId, PDO::PARAM_INT);
        return $stmt->execute() && $stmt->rowCount() > 0;
    }

    public function listInquiries(string $search = "", int $page = 1, int $perPage = 12): array
    {
        $pdo = $this->db();
        $whereSql = "";
        $params = [];

        if ($search !== "") {
            $q = "%" . strtolower($search) . "%";
            $whereSql = " WHERE (LOWER(name) LIKE :q1 OR LOWER(email) LIKE :q2 OR LOWER(subject) LIKE :q3 OR LOWER(message) LIKE :q4)";
            $params[":q1"] = $q;
            $params[":q2"] = $q;
            $params[":q3"] = $q;
            $params[":q4"] = $q;
        }

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM inquiries" . $whereSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        [$page, $totalPages, $offset] = $this->paginate($total, $page, $perPage);

        $sql = "SELECT inquiry_id, name, email, subject, message, submitted_at
                FROM inquiries" . $whereSql . "
                ORDER BY submitted_at DESC, inquiry_id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue(":limit", $perPage, PDO::PARAM_INT);
        $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll() ?: [];
        foreach ($items as &$item) {
            if (!empty($item["submitted_at"])) {
                $item["submitted_at"] = \formatUtcTimestamp((string) $item["submitted_at"], "M j, Y · g:i A");
            }
        }
        unset($item);

        return [
            "items" => $items,
            "total" => $total,
            "page" => $page,
            "per_page" => $perPage,
            "total_pages" => $totalPages,
        ];
    }

    public function deleteInquiry(int $inquiryId): bool
    {
        $stmt = $this->db()->prepare("DELETE FROM inquiries WHERE inquiry_id = :inquiry_id");
        $stmt->bindValue(":inquiry_id", $inquiryId, PDO::PARAM_INT);
        return $stmt->execute() && $stmt->rowCount() > 0;
    }

    private function scalar(string $sql): mixed
    {
        try {
            return $this->db()->query($sql)->fetchColumn();
        } catch (Throwable $e) {
            error_log("Admin scalar query failed ({$sql}): " . $e->getMessage());
            return 0;
        }
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function paginate(int $total, int $page, int $perPage): array
    {
        $perPage = max(1, min(50, $perPage));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;
        return [$page, $totalPages, $offset];
    }

    private function resolveLookupId(string $table, string $idColumn, string $name): ?int
    {
        if (!isset(self::LOOKUP_TABLES[$table]) || self::LOOKUP_TABLES[$table] !== $idColumn) {
            return null;
        }
        $stmt = $this->db()->prepare("SELECT {$idColumn} FROM {$table} WHERE name = :name LIMIT 1");
        $stmt->execute([":name" => trim($name)]);
        $id = $stmt->fetchColumn();
        return $id !== false && $id !== null ? (int) $id : null;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function extractCourseAndYearLevel(array $data): array
    {
        $hasCourseKey = array_key_exists("course", $data);
        $hasYearKey = array_key_exists("year_level", $data);

        if ($hasCourseKey || $hasYearKey) {
            $course = trim((string) ($data["course"] ?? ""));
            $yearLevel = trim((string) ($data["year_level"] ?? ""));
        } else {
            $combined = trim((string) ($data["course_year"] ?? ""));
            if ($combined === "") {
                $course = "";
                $yearLevel = "";
            } else {
                $parts = preg_split('/\s*(?:·|-)\s*/u', $combined, 2) ?: [$combined];
                $course = trim((string) ($parts[0] ?? ""));
                $yearLevel = trim((string) ($parts[1] ?? ""));
            }
        }

        return [
            $course !== "" ? mb_substr($course, 0, 150) : null,
            $yearLevel !== "" ? mb_substr($yearLevel, 0, 30) : null,
        ];
    }

    private function formatCourseYear(?string $course, ?string $yearLevel): string
    {
        $parts = array_filter(
            [trim((string) $course), trim((string) $yearLevel)],
            static fn(string $value): bool => $value !== ""
        );
        return implode(" · ", $parts);
    }

    private function toBool(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === "1" || $value === "t" || $value === "true";
    }
}
