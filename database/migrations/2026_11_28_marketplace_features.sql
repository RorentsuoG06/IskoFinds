USE db_pupmarket;

SET @transaction_type_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'marketplace_listings'
      AND column_name = 'transaction_type'
);

SET @transaction_type_migration = IF(
    @transaction_type_exists = 0,
    'ALTER TABLE marketplace_listings
        ADD COLUMN transaction_type VARCHAR(20) NOT NULL DEFAULT ''Selling'' AFTER price',
    'SELECT 1'
);

PREPARE add_transaction_type FROM @transaction_type_migration;
EXECUTE add_transaction_type;
DEALLOCATE PREPARE add_transaction_type;

SET @transaction_type_index_exists = (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'marketplace_listings'
      AND index_name = 'idx_marketplace_listings_tx_type'
);

SET @transaction_type_index_migration = IF(
    @transaction_type_index_exists = 0,
    'ALTER TABLE marketplace_listings ADD INDEX idx_marketplace_listings_tx_type (transaction_type)',
    'SELECT 1'
);

PREPARE add_transaction_type_index FROM @transaction_type_index_migration;
EXECUTE add_transaction_type_index;
DEALLOCATE PREPARE add_transaction_type_index;

CREATE TABLE IF NOT EXISTS marketplace_listing_images (
    image_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    listing_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_marketplace_listing_images_listing (listing_id, sort_order),
    CONSTRAINT fk_marketplace_listing_images_listing
        FOREIGN KEY (listing_id) REFERENCES marketplace_listings(listing_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS marketplace_comments (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS marketplace_seller_ratings (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
