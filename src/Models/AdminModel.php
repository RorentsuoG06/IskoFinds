<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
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
        "completed",
        "cancelled",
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
        $usersTotal = (int) $this->scalar("SELECT COUNT(*) FROM users");
        $adminsTotal = (int) $this->scalar("SELECT COUNT(*) FROM users WHERE " . $this->adminCondition(true));

        $listingsTotal = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_listings");
        $listingsValue = (float) $this->scalar("SELECT COALESCE(SUM(price), 0) FROM marketplace_listings");

        $txTotal = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_transactions");
        $txPending = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'pending'");
        $txAccepted = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'accepted'");
        $txCompleted = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'completed'");
        $txCancelled = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'cancelled'");
        $txVolume = (float) $this->scalar(
            "SELECT COALESCE(SUM(price_snapshot), 0) FROM marketplace_transactions WHERE status = 'completed'"
        );

        $pendingReports = (int) $this->scalar("SELECT COUNT(*) FROM marketplace_reports WHERE status = 'pending'");
        $pendingChatFlags = (int) $this->scalar("SELECT COUNT(*) FROM chat_flagged_messages WHERE status = 'pending'");
        $inquiriesTotal = (int) $this->scalar("SELECT COUNT(*) FROM inquiries");

        return [
            "users" => [
                "total" => $usersTotal,
                "admins" => $adminsTotal,
                "students" => max(0, $usersTotal - $adminsTotal),
            ],
            "listings" => [
                "total" => $listingsTotal,
                "total_value" => round($listingsValue, 2),
            ],
            "transactions" => [
                "total" => $txTotal,
                "pending" => $txPending,
                "accepted" => $txAccepted,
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
            "SELECT l.listing_id, l.name, l.price, l.category, l.transaction_type, l.created_at,
                    u.full_name AS seller_name, u.username AS seller_username
             FROM marketplace_listings l
             INNER JOIN users u ON u.user_id = l.seller_user_id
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
            $where[] = "(LOWER(full_name) LIKE :q OR LOWER(email) LIKE :q OR LOWER(username) LIKE :q)";
            $params[":q"] = "%" . strtolower($search) . "%";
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

        $sql = "SELECT user_id, full_name, email, username, course_year, contact_info, is_admin, created_at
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

        $stmt = $pdo->prepare(
            "INSERT INTO users (full_name, email, username, password, course_year, contact_info, is_admin)
             VALUES (:full_name, :email, :username, :password, :course_year, :contact_info, :is_admin){$returning}"
        );
        $stmt->bindValue(":full_name", $data["full_name"], PDO::PARAM_STR);
        $stmt->bindValue(":email", strtolower($data["email"]), PDO::PARAM_STR);
        $stmt->bindValue(":username", $data["username"], PDO::PARAM_STR);
        $stmt->bindValue(":password", password_hash($data["password"], PASSWORD_DEFAULT), PDO::PARAM_STR);
        $stmt->bindValue(":course_year", $data["course_year"] !== "" ? $data["course_year"] : null);
        $stmt->bindValue(":contact_info", $data["contact_info"] !== "" ? $data["contact_info"] : null);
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
        $fields = [
            "full_name = :full_name",
            "email = :email",
            "username = :username",
            "course_year = :course_year",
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
        $stmt->bindValue(":course_year", $data["course_year"] !== "" ? $data["course_year"] : null);
        $stmt->bindValue(":contact_info", $data["contact_info"] !== "" ? $data["contact_info"] : null);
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
        int $perPage = 12
    ): array {
        $pdo = $this->db();
        $where = [];
        $params = [];

        if ($search !== "") {
            $where[] = "(LOWER(l.name) LIKE :q OR LOWER(l.description) LIKE :q OR LOWER(u.full_name) LIKE :q OR LOWER(u.username) LIKE :q)";
            $params[":q"] = "%" . strtolower($search) . "%";
        }
        if ($category !== "all" && $category !== "") {
            $where[] = "l.category = :category";
            $params[":category"] = $category;
        }
        if ($txType !== "all" && $txType !== "") {
            $where[] = "l.transaction_type = :tx_type";
            $params[":tx_type"] = $txType;
        }

        $whereSql = $where ? " WHERE " . implode(" AND ", $where) : "";

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM marketplace_listings l
             INNER JOIN users u ON u.user_id = l.seller_user_id" . $whereSql
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        [$page, $totalPages, $offset] = $this->paginate($total, $page, $perPage);

        $sql = "SELECT l.listing_id, l.seller_user_id, l.name, l.price, l.transaction_type,
                       l.category, l.item_condition, l.description, l.image_path, l.created_at,
                       u.full_name AS seller_name, u.username AS seller_username
                FROM marketplace_listings l
                INNER JOIN users u ON u.user_id = l.seller_user_id" . $whereSql . "
                ORDER BY l.created_at DESC, l.listing_id DESC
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

    public function createListing(array $data): int
    {
        $pdo = $this->db();
        $isPgsql = $this->isPgsql();
        $returning = $isPgsql ? " RETURNING listing_id" : "";

        $stmt = $pdo->prepare(
            "INSERT INTO marketplace_listings
                (seller_user_id, name, price, transaction_type, category, item_condition, description, image_path)
             VALUES
                (:seller_user_id, :name, :price, :transaction_type, :category, :item_condition, :description, :image_path){$returning}"
        );
        $stmt->bindValue(":seller_user_id", (int) $data["seller_user_id"], PDO::PARAM_INT);
        $stmt->bindValue(":name", $data["name"], PDO::PARAM_STR);
        $stmt->bindValue(":price", (float) $data["price"]);
        $stmt->bindValue(":transaction_type", $data["transaction_type"], PDO::PARAM_STR);
        $stmt->bindValue(":category", $data["category"], PDO::PARAM_STR);
        $stmt->bindValue(":item_condition", $data["item_condition"], PDO::PARAM_STR);
        $stmt->bindValue(":description", $data["description"], PDO::PARAM_STR);
        $stmt->bindValue(":image_path", $data["image_path"], PDO::PARAM_STR);
        $stmt->execute();

        if ($isPgsql) {
            return (int) $stmt->fetchColumn();
        }
        return (int) $pdo->lastInsertId();
    }

    public function updateListing(int $listingId, array $data): bool
    {
        $stmt = $this->db()->prepare(
            "UPDATE marketplace_listings
             SET seller_user_id = :seller_user_id,
                 name = :name,
                 price = :price,
                 transaction_type = :transaction_type,
                 category = :category,
                 item_condition = :item_condition,
                 description = :description,
                 image_path = :image_path
             WHERE listing_id = :listing_id"
        );
        $stmt->bindValue(":seller_user_id", (int) $data["seller_user_id"], PDO::PARAM_INT);
        $stmt->bindValue(":name", $data["name"], PDO::PARAM_STR);
        $stmt->bindValue(":price", (float) $data["price"]);
        $stmt->bindValue(":transaction_type", $data["transaction_type"], PDO::PARAM_STR);
        $stmt->bindValue(":category", $data["category"], PDO::PARAM_STR);
        $stmt->bindValue(":item_condition", $data["item_condition"], PDO::PARAM_STR);
        $stmt->bindValue(":description", $data["description"], PDO::PARAM_STR);
        $stmt->bindValue(":image_path", $data["image_path"], PDO::PARAM_STR);
        $stmt->bindValue(":listing_id", $listingId, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function deleteListing(int $listingId): bool
    {
        $stmt = $this->db()->prepare("DELETE FROM marketplace_listings WHERE listing_id = :listing_id");
        $stmt->bindValue(":listing_id", $listingId, PDO::PARAM_INT);
        return $stmt->execute() && $stmt->rowCount() > 0;
    }

    public function getCategoriesSummary(): array
    {
        try {
            $rows = $this->db()->query(
                "SELECT category,
                        COUNT(*) AS listing_count,
                        COALESCE(AVG(price), 0) AS avg_price,
                        COALESCE(SUM(price), 0) AS total_value
                 FROM marketplace_listings
                 GROUP BY category
                 ORDER BY listing_count DESC, category ASC"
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
        $stmt = $this->db()->prepare(
            "UPDATE marketplace_listings SET category = :to_cat WHERE category = :from_cat"
        );
        $stmt->execute([
            ":to_cat" => $toCategory,
            ":from_cat" => $fromCategory,
        ]);
        return $stmt->rowCount();
    }

    public function listTransactions(string $search = "", string $status = "all", int $page = 1, int $perPage = 12): array
    {
        $pdo = $this->db();
        $where = [];
        $params = [];

        if ($search !== "") {
            $where[] = "(LOWER(listing_name_snapshot) LIKE :q OR LOWER(buyer_name_snapshot) LIKE :q OR LOWER(buyer_username_snapshot) LIKE :q OR LOWER(seller_name_snapshot) LIKE :q OR LOWER(seller_username_snapshot) LIKE :q)";
            $params[":q"] = "%" . strtolower($search) . "%";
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
            $whereSql = " WHERE (LOWER(name) LIKE :q OR LOWER(email) LIKE :q OR LOWER(subject) LIKE :q OR LOWER(message) LIKE :q)";
            $params[":q"] = "%" . strtolower($search) . "%";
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

        return [
            "items" => $stmt->fetchAll() ?: [],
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

    private function toBool(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === "1" || $value === "t" || $value === "true";
    }
}
