<?php
declare(strict_types=1);

/**
 * Ensures new marketplace feature columns/tables exist on an existing MySQL database.
 */
function ensureMarketplaceFeatureSchema(AppDatabaseConnection $conn): void
{
    static $ensured = false;
    if ($ensured || $conn->driver() === "pgsql") {
        return;
    }

    $colResult = appdb_query($conn, "SHOW COLUMNS FROM marketplace_listings LIKE 'transaction_type'");
    if ($colResult instanceof AppDatabaseResult) {
        $hasColumn = appdb_num_rows($colResult) > 0;
        appdb_free_result($colResult);
        if (!$hasColumn) {
            appdb_query(
                $conn,
                "ALTER TABLE marketplace_listings
                 ADD COLUMN transaction_type VARCHAR(20) NOT NULL DEFAULT 'Selling' AFTER price,
                 ADD INDEX idx_marketplace_listings_tx_type (transaction_type)"
            );
        }
    }

    $approvalColResult = appdb_query($conn, "SHOW COLUMNS FROM marketplace_listings LIKE 'approval_status'");
    if ($approvalColResult instanceof AppDatabaseResult) {
        $hasApprovalCol = appdb_num_rows($approvalColResult) > 0;
        appdb_free_result($approvalColResult);
        if (!$hasApprovalCol) {
            appdb_query(
                $conn,
                "ALTER TABLE marketplace_listings
                 ADD COLUMN approval_status VARCHAR(20) NOT NULL DEFAULT 'approved',
                 ADD COLUMN approval_note VARCHAR(500) NULL,
                 ADD COLUMN reviewed_by_user_id INT NULL,
                 ADD COLUMN reviewed_at TIMESTAMP NULL,
                 ADD INDEX idx_marketplace_listings_approval_created (approval_status, created_at)"
            );
            appdb_query(
                $conn,
                "ALTER TABLE marketplace_listings
                 ALTER COLUMN approval_status SET DEFAULT 'pending'"
            );
        }
    }

    appdb_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS marketplace_listing_images (
            image_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            listing_id INT UNSIGNED NOT NULL,
            image_path VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_marketplace_listing_images_listing (listing_id, sort_order),
            CONSTRAINT fk_marketplace_listing_images_listing
                FOREIGN KEY (listing_id) REFERENCES marketplace_listings(listing_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    appdb_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS marketplace_comments (
            comment_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            listing_id INT UNSIGNED NOT NULL,
            parent_comment_id BIGINT UNSIGNED NULL,
            user_id INT NOT NULL,
            comment_text TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_marketplace_comments_listing (listing_id, created_at),
            INDEX idx_marketplace_comments_parent (listing_id, parent_comment_id, created_at),
            CONSTRAINT fk_marketplace_comments_listing
                FOREIGN KEY (listing_id) REFERENCES marketplace_listings(listing_id) ON DELETE CASCADE,
            CONSTRAINT fk_marketplace_comments_parent
                FOREIGN KEY (parent_comment_id) REFERENCES marketplace_comments(comment_id) ON DELETE CASCADE,
            CONSTRAINT fk_marketplace_comments_user
                FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $parentColumnResult = appdb_query($conn, "SHOW COLUMNS FROM marketplace_comments LIKE 'parent_comment_id'");
    if ($parentColumnResult instanceof AppDatabaseResult) {
        $hasParentColumn = appdb_num_rows($parentColumnResult) > 0;
        appdb_free_result($parentColumnResult);
        if (!$hasParentColumn) {
            appdb_query(
                $conn,
                "ALTER TABLE marketplace_comments
                 ADD COLUMN parent_comment_id BIGINT UNSIGNED NULL AFTER listing_id,
                 ADD INDEX idx_marketplace_comments_parent (listing_id, parent_comment_id, created_at),
                 ADD CONSTRAINT fk_marketplace_comments_parent
                    FOREIGN KEY (parent_comment_id)
                    REFERENCES marketplace_comments(comment_id) ON DELETE CASCADE"
            );
        }
    }

    appdb_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS marketplace_seller_ratings (
            rating_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            seller_user_id INT NOT NULL,
            rater_user_id INT NOT NULL,
            listing_id INT UNSIGNED NULL,
            rating TINYINT UNSIGNED NOT NULL,
            review_text VARCHAR(500) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_marketplace_seller_rater (seller_user_id, rater_user_id),
            INDEX idx_marketplace_seller_ratings_seller (seller_user_id, created_at),
            CONSTRAINT fk_marketplace_seller_ratings_seller
                FOREIGN KEY (seller_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
            CONSTRAINT fk_marketplace_seller_ratings_rater
                FOREIGN KEY (rater_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
            CONSTRAINT fk_marketplace_seller_ratings_listing
                FOREIGN KEY (listing_id) REFERENCES marketplace_listings(listing_id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    appdb_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS marketplace_transactions (
            transaction_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            listing_id INT UNSIGNED NULL,
            listing_name_snapshot VARCHAR(120) NOT NULL,
            listing_image_snapshot VARCHAR(255) NOT NULL,
            transaction_type VARCHAR(20) NOT NULL,
            price_snapshot DECIMAL(10, 2) NOT NULL,
            buyer_user_id INT NULL,
            buyer_name_snapshot VARCHAR(100) NOT NULL,
            buyer_username_snapshot VARCHAR(50) NOT NULL,
            seller_user_id INT NULL,
            seller_name_snapshot VARCHAR(100) NOT NULL,
            seller_username_snapshot VARCHAR(50) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            buyer_confirmed_at TIMESTAMP NULL,
            seller_confirmed_at TIMESTAMP NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            accepted_at TIMESTAMP NULL,
            completed_at TIMESTAMP NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_marketplace_transactions_buyer_created (buyer_user_id, created_at),
            INDEX idx_marketplace_transactions_seller_created (seller_user_id, created_at),
            INDEX idx_marketplace_transactions_listing_status (listing_id, status),
            CONSTRAINT fk_marketplace_transactions_listing
                FOREIGN KEY (listing_id) REFERENCES marketplace_listings(listing_id) ON DELETE SET NULL,
            CONSTRAINT fk_marketplace_transactions_buyer
                FOREIGN KEY (buyer_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
            CONSTRAINT fk_marketplace_transactions_seller
                FOREIGN KEY (seller_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
            CONSTRAINT chk_marketplace_transactions_type
                CHECK (transaction_type IN ('Selling', 'Trading', 'Renting', 'Borrowing')),
            CONSTRAINT chk_marketplace_transactions_status
                CHECK (status IN ('pending', 'accepted', 'declined', 'cancelled', 'completed'))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    ensureChatSafetySchema($conn);

    appdb_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS user_notifications (
            notification_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            type VARCHAR(50) NOT NULL,
            title VARCHAR(160) NOT NULL,
            message TEXT NOT NULL,
            link_url VARCHAR(255) NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_notifications_user_unread_created (user_id, is_read, created_at),
            INDEX idx_user_notifications_user_created (user_id, created_at),
            CONSTRAINT fk_user_notifications_user
                FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $ensured = true;
}

/**
 * Ensures chat blocking and keyword/profanity auto-flagging tables exist on MySQL.
 */
function ensureChatSafetySchema(AppDatabaseConnection $conn): void
{
    static $ensured = false;
    if ($ensured || $conn->driver() === "pgsql") {
        return;
    }

    appdb_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS chat_user_blocks (
            block_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            blocker_user_id INT NOT NULL,
            blocked_user_id INT NOT NULL,
            reason VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_chat_user_blocks_pair (blocker_user_id, blocked_user_id),
            INDEX idx_chat_user_blocks_blocked (blocked_user_id),
            CONSTRAINT fk_chat_user_blocks_blocker
                FOREIGN KEY (blocker_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
            CONSTRAINT fk_chat_user_blocks_blocked
                FOREIGN KEY (blocked_user_id) REFERENCES users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    appdb_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS chat_flagged_messages (
            flag_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            sender_user_id INT NOT NULL,
            recipient_user_id INT NULL,
            channel_id VARCHAR(128) NULL,
            message_text TEXT NOT NULL,
            matched_keywords VARCHAR(500) NOT NULL,
            severity ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
            direction ENUM('outgoing', 'incoming') NOT NULL DEFAULT 'outgoing',
            status ENUM('pending', 'reviewed', 'dismissed', 'actioned') NOT NULL DEFAULT 'pending',
            moderator_user_id INT NULL,
            moderator_note TEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            reviewed_at DATETIME NULL,
            INDEX idx_chat_flagged_status_created (status, created_at),
            INDEX idx_chat_flagged_sender (sender_user_id, created_at),
            CONSTRAINT fk_chat_flagged_sender
                FOREIGN KEY (sender_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
            CONSTRAINT fk_chat_flagged_recipient
                FOREIGN KEY (recipient_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
            CONSTRAINT fk_chat_flagged_moderator
                FOREIGN KEY (moderator_user_id) REFERENCES users(user_id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $ensured = true;
}
