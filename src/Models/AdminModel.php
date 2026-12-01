<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Session;

class AdminModel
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

    private function &store(): array
    {
        Session::start();

        if (!isset($_SESSION["admin_panel_store"]) || !is_array($_SESSION["admin_panel_store"])) {
            $_SESSION["admin_panel_store"] = $this->defaultStore();
        }

        return $_SESSION["admin_panel_store"];
    }

    private function defaultStore(): array
    {
        return [
            "next_ids" => [
                "user" => 5,
                "listing" => 6,
                "transaction" => 4,
                "inquiry" => 3,
            ],
            "users" => [
                [
                    "user_id" => 1,
                    "full_name" => "IskoFinds Administrator",
                    "email" => "admin@iskolarngbayan.pup.edu.ph",
                    "username" => "isko_admin",
                    "password_hash" => password_hash("Admin@123456", PASSWORD_DEFAULT),
                    "course_year" => "Admin Office",
                    "contact_info" => "admin@iskolarngbayan.pup.edu.ph",
                    "is_admin" => true,
                    "created_at" => "2026-11-20 09:00:00",
                ],
                [
                    "user_id" => 2,
                    "full_name" => "PUPMarket Test Student",
                    "email" => "teststudent@iskolarngbayan.pup.edu.ph",
                    "username" => "pupmarket_test_student",
                    "password_hash" => password_hash("Student@123", PASSWORD_DEFAULT),
                    "course_year" => "BSIT 3-1",
                    "contact_info" => "0917-000-0001",
                    "is_admin" => false,
                    "created_at" => "2026-11-22 10:15:00",
                ],
                [
                    "user_id" => 3,
                    "full_name" => "PUPMarket Test Seller",
                    "email" => "testseller@iskolarngbayan.pup.edu.ph",
                    "username" => "pupmarket_test_seller",
                    "password_hash" => password_hash("Seller@123", PASSWORD_DEFAULT),
                    "course_year" => "BSBA 2-2",
                    "contact_info" => "0917-000-0002",
                    "is_admin" => false,
                    "created_at" => "2026-11-23 14:30:00",
                ],
                [
                    "user_id" => 4,
                    "full_name" => "Maria Clara Santos",
                    "email" => "mcsantos@iskolarngbayan.pup.edu.ph",
                    "username" => "mc_santos",
                    "password_hash" => password_hash("Student@123", PASSWORD_DEFAULT),
                    "course_year" => "BSA 4-1",
                    "contact_info" => "0918-555-0192",
                    "is_admin" => false,
                    "created_at" => "2026-11-25 16:45:00",
                ],
            ],
            "listings" => [
                [
                    "listing_id" => 1,
                    "seller_user_id" => 3,
                    "name" => "Data Structures in Java Book",
                    "price" => 550.00,
                    "transaction_type" => "Selling",
                    "category" => "Books",
                    "item_condition" => "Good",
                    "description" => "Clean copy with minimal highlights, ideal for CS/IT students.",
                    "image_path" => "images/datastructuresinjava.jpg",
                    "created_at" => "2026-11-26 09:20:00",
                ],
                [
                    "listing_id" => 2,
                    "seller_user_id" => 3,
                    "name" => "Modern Database Management Book",
                    "price" => 780.00,
                    "transaction_type" => "Selling",
                    "category" => "Books",
                    "item_condition" => "Good",
                    "description" => "Complete pages, well-kept textbook for database systems.",
                    "image_path" => "images/mdm.jpg",
                    "created_at" => "2026-11-27 11:00:00",
                ],
                [
                    "listing_id" => 3,
                    "seller_user_id" => 4,
                    "name" => "OOP Reviewer",
                    "price" => 50.00,
                    "transaction_type" => "Selling",
                    "category" => "School Supplies",
                    "item_condition" => "Like New",
                    "description" => "Printed Object-Oriented Programming reviewer with sample problems.",
                    "image_path" => "images/oopreviewer.jpg",
                    "created_at" => "2026-11-28 13:10:00",
                ],
                [
                    "listing_id" => 4,
                    "seller_user_id" => 4,
                    "name" => "PUPBC Uniform Set - Women",
                    "price" => 800.00,
                    "transaction_type" => "Selling",
                    "category" => "Uniforms",
                    "item_condition" => "Like New",
                    "description" => "Size Medium, worn only a few times.",
                    "image_path" => "images/unifset.jpg",
                    "created_at" => "2026-11-29 08:45:00",
                ],
                [
                    "listing_id" => 5,
                    "seller_user_id" => 2,
                    "name" => "Scientific Calculator fx-991ES",
                    "price" => 650.00,
                    "transaction_type" => "Renting",
                    "category" => "Electronics",
                    "item_condition" => "Good",
                    "description" => "Available for exam week rental or meetup at PUP Biñan.",
                    "image_path" => "images/iskofinds-logo.png",
                    "created_at" => "2026-11-30 15:00:00",
                ],
            ],
            "transactions" => [
                [
                    "transaction_id" => 1,
                    "listing_id" => 1,
                    "listing_name_snapshot" => "Data Structures in Java Book",
                    "listing_image_snapshot" => "images/datastructuresinjava.jpg",
                    "transaction_type" => "Selling",
                    "price_snapshot" => 550.00,
                    "buyer_user_id" => 2,
                    "buyer_name_snapshot" => "PUPMarket Test Student",
                    "buyer_username_snapshot" => "pupmarket_test_student",
                    "seller_user_id" => 3,
                    "seller_name_snapshot" => "PUPMarket Test Seller",
                    "seller_username_snapshot" => "pupmarket_test_seller",
                    "status" => "completed",
                    "created_at" => "2026-11-28 10:00:00",
                ],
                [
                    "transaction_id" => 2,
                    "listing_id" => 4,
                    "listing_name_snapshot" => "PUPBC Uniform Set - Women",
                    "listing_image_snapshot" => "images/unifset.jpg",
                    "transaction_type" => "Selling",
                    "price_snapshot" => 800.00,
                    "buyer_user_id" => 2,
                    "buyer_name_snapshot" => "PUPMarket Test Student",
                    "buyer_username_snapshot" => "pupmarket_test_student",
                    "seller_user_id" => 4,
                    "seller_name_snapshot" => "Maria Clara Santos",
                    "seller_username_snapshot" => "mc_santos",
                    "status" => "accepted",
                    "created_at" => "2026-11-29 14:20:00",
                ],
                [
                    "transaction_id" => 3,
                    "listing_id" => 5,
                    "listing_name_snapshot" => "Scientific Calculator fx-991ES",
                    "listing_image_snapshot" => "images/iskofinds-logo.png",
                    "transaction_type" => "Renting",
                    "price_snapshot" => 650.00,
                    "buyer_user_id" => 4,
                    "buyer_name_snapshot" => "Maria Clara Santos",
                    "buyer_username_snapshot" => "mc_santos",
                    "seller_user_id" => 2,
                    "seller_name_snapshot" => "PUPMarket Test Student",
                    "seller_username_snapshot" => "pupmarket_test_student",
                    "status" => "pending",
                    "created_at" => "2026-11-30 16:05:00",
                ],
            ],
            "inquiries" => [
                [
                    "inquiry_id" => 1,
                    "name" => "Juan Dela Cruz",
                    "email" => "jdelacruz@iskolarngbayan.pup.edu.ph",
                    "subject" => "Verification question",
                    "message" => "How long does student email OTP verification usually take?",
                    "submitted_at" => "2026-11-29 09:30:00",
                ],
                [
                    "inquiry_id" => 2,
                    "name" => "Ana Reyes",
                    "email" => "areyes@iskolarngbayan.pup.edu.ph",
                    "subject" => "Campus meetup guidelines",
                    "message" => "Where is the recommended meetup spot inside PUP Biñan?",
                    "submitted_at" => "2026-11-30 11:15:00",
                ],
            ],
        ];
    }

    public function authenticateAdmin(string $identifier, string $password): array
    {
        $store = &$this->store();
        $needle = strtolower(trim($identifier));

        foreach ($store["users"] as $user) {
            $emailMatch = strtolower((string) $user["email"]) === $needle;
            $usernameMatch = strtolower((string) $user["username"]) === $needle;

            if ($emailMatch || $usernameMatch) {
                if (!password_verify($password, (string) $user["password_hash"])) {
                    return ["ok" => false, "reason" => "invalid"];
                }
                if (empty($user["is_admin"])) {
                    return ["ok" => false, "reason" => "forbidden"];
                }
                return ["ok" => true, "user" => $user];
            }
        }

        return ["ok" => false, "reason" => "invalid"];
    }

    public function getDashboardStats(): array
    {
        $store = &$this->store();
        $users = $store["users"];
        $listings = $store["listings"];
        $transactions = $store["transactions"];
        $inquiries = $store["inquiries"];

        $adminsTotal = count(array_filter($users, static fn(array $u): bool => !empty($u["is_admin"])));
        $listingsValue = array_reduce($listings, static fn(float $sum, array $l): float => $sum + (float) $l["price"], 0.0);

        $txPending = count(array_filter($transactions, static fn(array $t): bool => $t["status"] === "pending"));
        $txAccepted = count(array_filter($transactions, static fn(array $t): bool => $t["status"] === "accepted"));
        $txCompleted = count(array_filter($transactions, static fn(array $t): bool => $t["status"] === "completed"));
        $txCancelled = count(array_filter($transactions, static fn(array $t): bool => $t["status"] === "cancelled"));
        $txVolume = array_reduce(
            $transactions,
            static fn(float $sum, array $t): float => $t["status"] === "completed" ? $sum + (float) $t["price_snapshot"] : $sum,
            0.0
        );

        return [
            "users" => [
                "total" => count($users),
                "admins" => $adminsTotal,
                "students" => max(0, count($users) - $adminsTotal),
            ],
            "listings" => [
                "total" => count($listings),
                "total_value" => round($listingsValue, 2),
            ],
            "transactions" => [
                "total" => count($transactions),
                "pending" => $txPending,
                "accepted" => $txAccepted,
                "completed" => $txCompleted,
                "cancelled" => $txCancelled,
                "completed_volume" => round($txVolume, 2),
            ],
            "moderation" => [
                "pending_reports" => 0,
                "pending_chat_flags" => 0,
            ],
            "inquiries" => [
                "total" => count($inquiries),
            ],
            "categories" => $this->getCategoriesSummary(),
        ];
    }

    public function getRecentActivity(): array
    {
        $store = &$this->store();
        $listings = $this->enrichListings($store["listings"], $store["users"]);
        $transactions = array_reverse($store["transactions"]);
        $users = array_reverse($store["users"]);

        return [
            "listings" => array_slice(array_reverse($listings), 0, 5),
            "transactions" => array_slice($transactions, 0, 5),
            "users" => array_slice($users, 0, 5),
        ];
    }

    public function listUsers(string $search = "", string $role = "all", int $page = 1, int $perPage = 12): array
    {
        $store = &$this->store();
        $items = array_reverse($store["users"]);

        $items = array_values(array_filter($items, static function (array $u) use ($search, $role): bool {
            if ($role === "admin" && empty($u["is_admin"])) {
                return false;
            }
            if ($role === "student" && !empty($u["is_admin"])) {
                return false;
            }
            if ($search !== "") {
                $q = strtolower($search);
                $haystack = strtolower($u["full_name"] . " " . $u["email"] . " " . $u["username"]);
                if (!str_contains($haystack, $q)) {
                    return false;
                }
            }
            return true;
        }));

        foreach ($items as &$item) {
            unset($item["password_hash"]);
        }
        unset($item);

        return $this->paginateArray($items, $page, $perPage);
    }

    public function getAllUsersBrief(): array
    {
        $store = &$this->store();
        return array_map(static fn(array $u): array => [
            "user_id" => $u["user_id"],
            "full_name" => $u["full_name"],
            "username" => $u["username"],
            "email" => $u["email"],
        ], $store["users"]);
    }

    public function userExistsByEmailOrUsername(string $email, string $username, ?int $excludeUserId = null): bool
    {
        $store = &$this->store();
        $emailLower = strtolower($email);
        $usernameLower = strtolower($username);

        foreach ($store["users"] as $u) {
            if ($excludeUserId !== null && (int) $u["user_id"] === $excludeUserId) {
                continue;
            }
            if (strtolower((string) $u["email"]) === $emailLower || strtolower((string) $u["username"]) === $usernameLower) {
                return true;
            }
        }
        return false;
    }

    public function createUser(array $data): int
    {
        $store = &$this->store();
        $id = (int) $store["next_ids"]["user"]++;

        $store["users"][] = [
            "user_id" => $id,
            "full_name" => $data["full_name"],
            "email" => strtolower($data["email"]),
            "username" => $data["username"],
            "password_hash" => password_hash($data["password"], PASSWORD_DEFAULT),
            "course_year" => $data["course_year"],
            "contact_info" => $data["contact_info"],
            "is_admin" => !empty($data["is_admin"]),
            "created_at" => date("Y-m-d H:i:s"),
        ];

        return $id;
    }

    public function updateUser(int $userId, array $data): bool
    {
        $store = &$this->store();
        foreach ($store["users"] as &$u) {
            if ((int) $u["user_id"] === $userId) {
                $u["full_name"] = $data["full_name"];
                $u["email"] = strtolower($data["email"]);
                $u["username"] = $data["username"];
                $u["course_year"] = $data["course_year"];
                $u["contact_info"] = $data["contact_info"];
                $u["is_admin"] = !empty($data["is_admin"]);
                if (!empty($data["password"])) {
                    $u["password_hash"] = password_hash($data["password"], PASSWORD_DEFAULT);
                }
                return true;
            }
        }
        return false;
    }

    public function deleteUser(int $userId): bool
    {
        $store = &$this->store();
        $before = count($store["users"]);
        $store["users"] = array_values(array_filter(
            $store["users"],
            static fn(array $u): bool => (int) $u["user_id"] !== $userId
        ));
        if (count($store["users"]) === $before) {
            return false;
        }
        $store["listings"] = array_values(array_filter(
            $store["listings"],
            static fn(array $l): bool => (int) $l["seller_user_id"] !== $userId
        ));
        return true;
    }

    public function listListings(
        string $search = "",
        string $category = "all",
        string $txType = "all",
        int $page = 1,
        int $perPage = 12
    ): array {
        $store = &$this->store();
        $enriched = array_reverse($this->enrichListings($store["listings"], $store["users"]));

        $filtered = array_values(array_filter($enriched, static function (array $item) use ($search, $category, $txType): bool {
            if ($category !== "all" && $category !== "" && $item["category"] !== $category) {
                return false;
            }
            if ($txType !== "all" && $txType !== "" && $item["transaction_type"] !== $txType) {
                return false;
            }
            if ($search !== "") {
                $q = strtolower($search);
                $haystack = strtolower($item["name"] . " " . $item["description"] . " " . $item["seller_name"] . " " . $item["seller_username"]);
                if (!str_contains($haystack, $q)) {
                    return false;
                }
            }
            return true;
        }));

        return $this->paginateArray($filtered, $page, $perPage);
    }

    public function createListing(array $data): int
    {
        $store = &$this->store();
        $id = (int) $store["next_ids"]["listing"]++;

        $store["listings"][] = [
            "listing_id" => $id,
            "seller_user_id" => (int) $data["seller_user_id"],
            "name" => $data["name"],
            "price" => (float) $data["price"],
            "transaction_type" => $data["transaction_type"],
            "category" => $data["category"],
            "item_condition" => $data["item_condition"],
            "description" => $data["description"],
            "image_path" => $data["image_path"],
            "created_at" => date("Y-m-d H:i:s"),
        ];

        return $id;
    }

    public function updateListing(int $listingId, array $data): bool
    {
        $store = &$this->store();
        foreach ($store["listings"] as &$l) {
            if ((int) $l["listing_id"] === $listingId) {
                $l["seller_user_id"] = (int) $data["seller_user_id"];
                $l["name"] = $data["name"];
                $l["price"] = (float) $data["price"];
                $l["transaction_type"] = $data["transaction_type"];
                $l["category"] = $data["category"];
                $l["item_condition"] = $data["item_condition"];
                $l["description"] = $data["description"];
                $l["image_path"] = $data["image_path"];
                return true;
            }
        }
        return false;
    }

    public function deleteListing(int $listingId): bool
    {
        $store = &$this->store();
        $before = count($store["listings"]);
        $store["listings"] = array_values(array_filter(
            $store["listings"],
            static fn(array $l): bool => (int) $l["listing_id"] !== $listingId
        ));
        return count($store["listings"]) < $before;
    }

    public function getCategoriesSummary(): array
    {
        $store = &$this->store();
        $buckets = [];
        foreach (self::VALID_CATEGORIES as $cat) {
            $buckets[$cat] = [
                "category" => $cat,
                "listing_count" => 0,
                "total_value" => 0.0,
                "avg_price" => 0.0,
            ];
        }

        foreach ($store["listings"] as $l) {
            $cat = (string) $l["category"];
            if (!isset($buckets[$cat])) {
                $buckets[$cat] = [
                    "category" => $cat,
                    "listing_count" => 0,
                    "total_value" => 0.0,
                    "avg_price" => 0.0,
                ];
            }
            $buckets[$cat]["listing_count"]++;
            $buckets[$cat]["total_value"] += (float) $l["price"];
        }

        foreach ($buckets as &$b) {
            $b["total_value"] = round($b["total_value"], 2);
            $b["avg_price"] = $b["listing_count"] > 0 ? round($b["total_value"] / $b["listing_count"], 2) : 0.0;
        }
        unset($b);

        return array_values($buckets);
    }

    public function reassignCategory(string $fromCategory, string $toCategory): int
    {
        $store = &$this->store();
        $count = 0;
        foreach ($store["listings"] as &$l) {
            if ($l["category"] === $fromCategory) {
                $l["category"] = $toCategory;
                $count++;
            }
        }
        return $count;
    }

    public function listTransactions(string $search = "", string $status = "all", int $page = 1, int $perPage = 12): array
    {
        $store = &$this->store();
        $items = array_reverse($store["transactions"]);

        $filtered = array_values(array_filter($items, static function (array $tx) use ($search, $status): bool {
            if ($status !== "all" && $status !== "" && $tx["status"] !== $status) {
                return false;
            }
            if ($search !== "") {
                $q = strtolower($search);
                $haystack = strtolower(
                    $tx["listing_name_snapshot"] . " " .
                    $tx["buyer_name_snapshot"] . " " .
                    $tx["buyer_username_snapshot"] . " " .
                    $tx["seller_name_snapshot"] . " " .
                    $tx["seller_username_snapshot"]
                );
                if (!str_contains($haystack, $q)) {
                    return false;
                }
            }
            return true;
        }));

        return $this->paginateArray($filtered, $page, $perPage);
    }

    public function updateTransactionStatus(int $transactionId, string $status): bool
    {
        $store = &$this->store();
        foreach ($store["transactions"] as &$tx) {
            if ((int) $tx["transaction_id"] === $transactionId) {
                $tx["status"] = $status;
                return true;
            }
        }
        return false;
    }

    public function deleteTransaction(int $transactionId): bool
    {
        $store = &$this->store();
        $before = count($store["transactions"]);
        $store["transactions"] = array_values(array_filter(
            $store["transactions"],
            static fn(array $tx): bool => (int) $tx["transaction_id"] !== $transactionId
        ));
        return count($store["transactions"]) < $before;
    }

    public function listInquiries(string $search = "", int $page = 1, int $perPage = 12): array
    {
        $store = &$this->store();
        $items = array_reverse($store["inquiries"]);

        $filtered = array_values(array_filter($items, static function (array $inq) use ($search): bool {
            if ($search === "") {
                return true;
            }
            $q = strtolower($search);
            $haystack = strtolower($inq["name"] . " " . $inq["email"] . " " . $inq["subject"] . " " . $inq["message"]);
            return str_contains($haystack, $q);
        }));

        return $this->paginateArray($filtered, $page, $perPage);
    }

    public function deleteInquiry(int $inquiryId): bool
    {
        $store = &$this->store();
        $before = count($store["inquiries"]);
        $store["inquiries"] = array_values(array_filter(
            $store["inquiries"],
            static fn(array $inq): bool => (int) $inq["inquiry_id"] !== $inquiryId
        ));
        return count($store["inquiries"]) < $before;
    }

    private function enrichListings(array $listings, array $users): array
    {
        $usersById = [];
        foreach ($users as $u) {
            $usersById[(int) $u["user_id"]] = $u;
        }

        return array_map(static function (array $l) use ($usersById): array {
            $seller = $usersById[(int) $l["seller_user_id"]] ?? null;
            $l["seller_name"] = $seller ? $seller["full_name"] : "Unknown Seller";
            $l["seller_username"] = $seller ? $seller["username"] : "unknown";
            return $l;
        }, $listings);
    }

    private function paginateArray(array $items, int $page, int $perPage): array
    {
        $perPage = max(1, min(50, $perPage));
        $total = count($items);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        return [
            "items" => array_slice($items, $offset, $perPage),
            "total" => $total,
            "page" => $page,
            "per_page" => $perPage,
            "total_pages" => $totalPages,
        ];
    }
}
