-- Marketplace transaction history and receipt snapshots for MySQL/MariaDB.
CREATE TABLE IF NOT EXISTS marketplace_transactions (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
