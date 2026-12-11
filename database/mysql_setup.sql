CREATE DATABASE IF NOT EXISTS db_pupmarket;

USE db_pupmarket;

CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    course_year VARCHAR(100) NULL,
    contact_info VARCHAR(100) NULL,
    bio VARCHAR(255) NULL,
    avatar_path VARCHAR(255) NULL,
    is_admin TINYINT(1) NOT NULL DEFAULT 0,
    nexconn_user_id CHAR(32) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_nexconn_user_id (nexconn_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Development-only accounts; remove these before deploying to production.
INSERT IGNORE INTO users (full_name, email, username, password) VALUES
    (
        'PUPMarket Test Student',
        'teststudent@iskolarngbayan.pup.edu.ph',
        'pupmarket_test_student',
        '$2y$10$mEqtG0bwX.FafuoV4YeVK.Le3Pvy932bPnOzmAhYqtMgxhAYOREUq'
    ),
    (
        'PUPMarket Test Seller',
        'testseller@iskolarngbayan.pup.edu.ph',
        'pupmarket_test_seller',
        '$2y$10$kQeIHJmA73qS00.nIxAVa.hFNcc4uMQJKqdTnZ1SyU4uhwZFHlkqy'
    );

CREATE TABLE IF NOT EXISTS email_otps (
    otp_id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email_created (email, created_at)
);

CREATE TABLE IF NOT EXISTS password_resets (
    reset_id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reset_email_created (email, created_at)
);

CREATE TABLE IF NOT EXISTS remember_tokens (
    selector CHAR(32) NOT NULL PRIMARY KEY,
    token_hash CHAR(64) NOT NULL,
    user_id INT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_remember_tokens_user (user_id),
    INDEX idx_remember_tokens_expiry (expires_at),
    CONSTRAINT fk_remember_tokens_user
        FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inquiries (
    inquiry_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    subject VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS marketplace_listings (
    listing_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seller_user_id INT NOT NULL,
    name VARCHAR(120) NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    transaction_type VARCHAR(20) NOT NULL DEFAULT 'Selling',
    category VARCHAR(50) NOT NULL,
    item_condition VARCHAR(20) NOT NULL,
    description TEXT NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    approval_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    approval_note VARCHAR(500) NULL,
    reviewed_by_user_id INT NULL,
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_marketplace_listings_created (created_at),
    INDEX idx_marketplace_listings_seller (seller_user_id),
    INDEX idx_marketplace_listings_tx_type (transaction_type),
    INDEX idx_marketplace_listings_approval_created (approval_status, created_at),
    CONSTRAINT fk_marketplace_listings_seller
        FOREIGN KEY (seller_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_marketplace_listings_reviewer
        FOREIGN KEY (reviewed_by_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    CONSTRAINT chk_marketplace_listings_approval_status
        CHECK (approval_status IN ('pending', 'approved', 'rejected'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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

CREATE TABLE IF NOT EXISTS marketplace_reports (
    report_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reporter_user_id INT NOT NULL,
    listing_id INT UNSIGNED NULL,
    reported_user_id INT NULL,
    target_type ENUM('listing', 'seller') NOT NULL,
    listing_name_snapshot VARCHAR(120) NOT NULL,
    reported_username_snapshot VARCHAR(50) NOT NULL,
    reason VARCHAR(50) NOT NULL,
    details TEXT NULL,
    status ENUM('pending', 'reviewed', 'dismissed', 'actioned') NOT NULL DEFAULT 'pending',
    moderator_user_id INT NULL,
    moderator_note TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    UNIQUE KEY uq_marketplace_reporter_listing_target (reporter_user_id, listing_id, target_type),
    INDEX idx_marketplace_reports_status_created (status, created_at),
    INDEX idx_marketplace_reports_listing (listing_id),
    INDEX idx_marketplace_reports_user (reported_user_id),
    CONSTRAINT fk_marketplace_reports_reporter
        FOREIGN KEY (reporter_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_marketplace_reports_listing
        FOREIGN KEY (listing_id) REFERENCES marketplace_listings(listing_id) ON DELETE SET NULL,
    CONSTRAINT fk_marketplace_reports_reported_user
        FOREIGN KEY (reported_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    CONSTRAINT fk_marketplace_reports_moderator
        FOREIGN KEY (moderator_user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO marketplace_listings (
    seller_user_id,
    name,
    price,
    category,
    item_condition,
    description,
    image_path
)
SELECT
    demo_seller.user_id,
    sample.name,
    sample.price,
    sample.category,
    sample.item_condition,
    sample.description,
    sample.image_path
FROM users AS demo_seller
CROSS JOIN (
    SELECT
        'Data Structures in Java Book' AS name,
        550.00 AS price,
        'Books' AS category,
        'Good' AS item_condition,
        'Programming book with minimal highlights.' AS description,
        'images/datastructuresinjava.jpg' AS image_path
    UNION ALL SELECT
        'Modern Database Management Book',
        780.00,
        'Books',
        'Good',
        'Database management textbook useful for studying database concepts and systems.',
        'images/mdm.jpg'
    UNION ALL SELECT
        'OOP Reviewer',
        50.00,
        'Books',
        'Like New',
        'Printed reviewer for 1st semester midterm exam.',
        'images/oopreviewer.jpg'
    UNION ALL SELECT
        'PUPBC Uniform Set - Women',
        800.00,
        'Uniforms',
        'Like New',
        'Large Size. Uniform set with pants. Contact me for the other details.',
        'images/unifset.jpg'
    UNION ALL SELECT
        'PE Uniform Top only',
        320.00,
        'Uniforms',
        'Good',
        'Size medium. All goods pa.',
        'images/peunif.jpg'
    UNION ALL SELECT
        'CASIO Scientific Calculator',
        700.00,
        'Electronics',
        'Good',
        'Scientific calculator in good working condition, suitable for school and mathematical use.',
        'images/calc.jpg'
    UNION ALL SELECT
        'Logitech Wireless Mouse',
        680.00,
        'Electronics',
        'Good',
        'Wireless mouse in good working condition. Suitable for laptops, computers, and everyday school use.',
        'images/mouse.jpg'
    UNION ALL SELECT
        '1 Ream A4 Hard Copy Bond paper',
        280.00,
        'School Supplies',
        'New',
        '1 ream of A4 bond paper containing 500 sheets. Suitable for printing school requirements and documents.',
        'images/bndpaper.jpg'
    UNION ALL SELECT
        'Mica Paper Set',
        280.00,
        'School Supplies',
        'New',
        'Brand new mica paper set suitable for school projects, covers, and other printing needs.',
        'images/mica.jpg'
    UNION ALL SELECT
        'Homemade Cookies',
        10.00,
        'Others',
        'New',
        'Freshly made homemade cookies available in Matcha, Choco, and Red Velvet flavors. PHP 10 per piece.',
        'images/cookie.jpg'
) AS sample
WHERE demo_seller.username = 'pupmarket_test_seller'
  AND NOT EXISTS (
      SELECT 1
      FROM marketplace_listings AS existing
      WHERE existing.seller_user_id = demo_seller.user_id
        AND existing.name = sample.name
        AND existing.image_path = sample.image_path
  );


-- IskoFinds marketplace views, stored procedures, and error handling.
-- Database: db_pupmarket
-- Compatible with MySQL 8.0+ and compatible MariaDB versions.

USE db_pupmarket;

-- =========================================================
-- VIEWS
-- =========================================================

-- Approved listings with seller details, ratings, comments, and image counts.
CREATE OR REPLACE VIEW vw_approved_marketplace_listings AS
SELECT
    ml.listing_id,
    ml.seller_user_id,
    u.username AS seller_username,
    u.full_name AS seller_name,
    u.avatar_path AS seller_avatar,
    ml.name AS listing_name,
    ml.price,
    ml.transaction_type,
    ml.category,
    ml.item_condition,
    ml.description,
    ml.image_path,
    ml.created_at,
    COALESCE(r.average_rating, 0.00) AS seller_average_rating,
    COALESCE(r.total_ratings, 0) AS seller_total_ratings,
    COALESCE(c.total_comments, 0) AS total_comments,
    COALESCE(i.total_images, 0) AS additional_image_count
FROM marketplace_listings AS ml
INNER JOIN users AS u
    ON u.user_id = ml.seller_user_id
LEFT JOIN (
    SELECT
        seller_user_id,
        AVG(rating) AS average_rating,
        COUNT(*) AS total_ratings
    FROM marketplace_seller_ratings
    GROUP BY seller_user_id
) AS r
    ON r.seller_user_id = ml.seller_user_id
LEFT JOIN (
    SELECT listing_id, COUNT(*) AS total_comments
    FROM marketplace_comments
    GROUP BY listing_id
) AS c
    ON c.listing_id = ml.listing_id
LEFT JOIN (
    SELECT listing_id, COUNT(*) AS total_images
    FROM marketplace_listing_images
    GROUP BY listing_id
) AS i
    ON i.listing_id = ml.listing_id
WHERE ml.approval_status = 'approved';

-- Seller dashboard statistics without multiplying listing and transaction rows.
CREATE OR REPLACE VIEW vw_seller_marketplace_summary AS
SELECT
    u.user_id,
    u.username,
    u.full_name,
    u.avatar_path,
    COALESCE(l.total_listings, 0) AS total_listings,
    COALESCE(l.approved_listings, 0) AS approved_listings,
    COALESCE(l.pending_listings, 0) AS pending_listings,
    COALESCE(l.rejected_listings, 0) AS rejected_listings,
    COALESCE(t.pending_transactions, 0) AS pending_transactions,
    COALESCE(t.completed_transactions, 0) AS completed_transactions,
    COALESCE(r.average_rating, 0.00) AS average_rating,
    COALESCE(r.total_ratings, 0) AS total_ratings
FROM users AS u
LEFT JOIN (
    SELECT
        seller_user_id,
        COUNT(*) AS total_listings,
        SUM(approval_status = 'approved') AS approved_listings,
        SUM(approval_status = 'pending') AS pending_listings,
        SUM(approval_status = 'rejected') AS rejected_listings
    FROM marketplace_listings
    GROUP BY seller_user_id
) AS l
    ON l.seller_user_id = u.user_id
LEFT JOIN (
    SELECT
        seller_user_id,
        SUM(status = 'pending') AS pending_transactions,
        SUM(status = 'completed') AS completed_transactions
    FROM marketplace_transactions
    GROUP BY seller_user_id
) AS t
    ON t.seller_user_id = u.user_id
LEFT JOIN (
    SELECT
        seller_user_id,
        AVG(rating) AS average_rating,
        COUNT(*) AS total_ratings
    FROM marketplace_seller_ratings
    GROUP BY seller_user_id
) AS r
    ON r.seller_user_id = u.user_id;

-- Transaction history with buyer and seller information saved at transaction time.
CREATE OR REPLACE VIEW vw_marketplace_transaction_history AS
SELECT
    mt.transaction_id,
    mt.listing_id,
    mt.listing_name_snapshot AS listing_name,
    mt.listing_image_snapshot AS listing_image,
    mt.transaction_type,
    mt.price_snapshot AS agreed_price,
    mt.buyer_user_id,
    mt.buyer_name_snapshot AS buyer_name,
    mt.buyer_username_snapshot AS buyer_username,
    mt.seller_user_id,
    mt.seller_name_snapshot AS seller_name,
    mt.seller_username_snapshot AS seller_username,
    mt.status,
    mt.created_at,
    mt.accepted_at,
    mt.buyer_confirmed_at,
    mt.seller_confirmed_at,
    mt.completed_at,
    mt.updated_at
FROM marketplace_transactions AS mt;

-- Pending reports with reporter and moderator account names.
CREATE OR REPLACE VIEW vw_pending_marketplace_reports AS
SELECT
    mr.report_id,
    mr.target_type,
    mr.listing_id,
    mr.listing_name_snapshot,
    mr.reported_user_id,
    mr.reported_username_snapshot,
    mr.reason,
    mr.details,
    mr.status,
    mr.created_at,
    reporter.username AS reporter_username,
    moderator.username AS moderator_username
FROM marketplace_reports AS mr
INNER JOIN users AS reporter
    ON reporter.user_id = mr.reporter_user_id
LEFT JOIN users AS moderator
    ON moderator.user_id = mr.moderator_user_id
WHERE mr.status = 'pending';

-- =========================================================
-- STORED PROCEDURES
-- =========================================================

DELIMITER //

-- Searches approved listings using optional filters and pagination.
DROP PROCEDURE IF EXISTS sp_search_approved_listings//
CREATE PROCEDURE sp_search_approved_listings(
    IN p_keyword VARCHAR(120),
    IN p_category VARCHAR(50),
    IN p_transaction_type VARCHAR(20),
    IN p_min_price DECIMAL(10,2),
    IN p_max_price DECIMAL(10,2),
    IN p_limit INT,
    IN p_offset INT
)
BEGIN
    DECLARE v_limit INT DEFAULT 20;
    DECLARE v_offset INT DEFAULT 0;
    DECLARE v_sqlstate CHAR(5) DEFAULT '00000';
    DECLARE v_message TEXT DEFAULT '';

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        GET DIAGNOSTICS CONDITION 1
            v_sqlstate = RETURNED_SQLSTATE,
            v_message = MESSAGE_TEXT;
        SELECT 'ERROR' AS result,
               v_sqlstate AS sqlstate_code,
               v_message AS message;
    END;

    IF p_min_price IS NOT NULL AND p_min_price < 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Minimum price cannot be negative.';
    END IF;

    IF p_max_price IS NOT NULL AND p_max_price < 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Maximum price cannot be negative.';
    END IF;

    IF p_min_price IS NOT NULL AND p_max_price IS NOT NULL
       AND p_min_price > p_max_price THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Minimum price cannot exceed maximum price.';
    END IF;

    SET v_limit = CASE
        WHEN p_limit IS NULL OR p_limit < 1 THEN 20
        WHEN p_limit > 100 THEN 100
        ELSE p_limit
    END;

    SET v_offset = CASE
        WHEN p_offset IS NULL OR p_offset < 0 THEN 0
        ELSE p_offset
    END;

    SELECT
        listing_id,
        seller_user_id,
        seller_username,
        seller_name,
        seller_avatar,
        listing_name,
        price,
        transaction_type,
        category,
        item_condition,
        description,
        image_path,
        created_at,
        seller_average_rating,
        seller_total_ratings,
        total_comments,
        additional_image_count
    FROM vw_approved_marketplace_listings
    WHERE (
        p_keyword IS NULL OR TRIM(p_keyword) = ''
        OR listing_name LIKE CONCAT('%', TRIM(p_keyword), '%')
        OR description LIKE CONCAT('%', TRIM(p_keyword), '%')
    )
      AND (p_category IS NULL OR TRIM(p_category) = ''
           OR category = TRIM(p_category))
      AND (p_transaction_type IS NULL OR TRIM(p_transaction_type) = ''
           OR transaction_type = TRIM(p_transaction_type))
      AND (p_min_price IS NULL OR price >= p_min_price)
      AND (p_max_price IS NULL OR price <= p_max_price)
    ORDER BY created_at DESC, listing_id DESC
    LIMIT v_limit OFFSET v_offset;
END//

-- Counts a seller's listings by approval status using OUT parameters.
DROP PROCEDURE IF EXISTS sp_count_seller_listings//
CREATE PROCEDURE sp_count_seller_listings(
    IN p_seller_user_id INT,
    OUT p_total_listings INT,
    OUT p_approved_listings INT,
    OUT p_pending_listings INT,
    OUT p_rejected_listings INT
)
BEGIN
    DECLARE v_sqlstate CHAR(5) DEFAULT '00000';
    DECLARE v_message TEXT DEFAULT '';

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        GET DIAGNOSTICS CONDITION 1
            v_sqlstate = RETURNED_SQLSTATE,
            v_message = MESSAGE_TEXT;
        SET p_total_listings = 0;
        SET p_approved_listings = 0;
        SET p_pending_listings = 0;
        SET p_rejected_listings = 0;
        SELECT 'ERROR' AS result,
               v_sqlstate AS sqlstate_code,
               v_message AS message;
    END;

    SET p_total_listings = 0;
    SET p_approved_listings = 0;
    SET p_pending_listings = 0;
    SET p_rejected_listings = 0;

    IF p_seller_user_id IS NULL OR p_seller_user_id <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A valid seller user ID is required.';
    END IF;

    SELECT
        COUNT(*),
        COALESCE(SUM(approval_status = 'approved'), 0),
        COALESCE(SUM(approval_status = 'pending'), 0),
        COALESCE(SUM(approval_status = 'rejected'), 0)
    INTO
        p_total_listings,
        p_approved_listings,
        p_pending_listings,
        p_rejected_listings
    FROM marketplace_listings
    WHERE seller_user_id = p_seller_user_id;
END//

-- Retrieves one approved marketplace listing by its ID.
DROP PROCEDURE IF EXISTS sp_get_approved_listing//
CREATE PROCEDURE sp_get_approved_listing(
    IN p_listing_id INT
)
BEGIN
    DECLARE v_sqlstate CHAR(5) DEFAULT '00000';
    DECLARE v_message TEXT DEFAULT '';

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        GET DIAGNOSTICS CONDITION 1
            v_sqlstate = RETURNED_SQLSTATE,
            v_message = MESSAGE_TEXT;
        SELECT 'ERROR' AS result,
               v_sqlstate AS sqlstate_code,
               v_message AS message;
    END;

    IF p_listing_id IS NULL OR p_listing_id <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A valid listing ID is required.';
    END IF;

    SELECT *
    FROM vw_approved_marketplace_listings
    WHERE listing_id = p_listing_id;
END//

-- Retrieves a user's transaction history as buyer, seller, or both.
DROP PROCEDURE IF EXISTS sp_get_user_transactions//
CREATE PROCEDURE sp_get_user_transactions(
    IN p_user_id INT,
    IN p_role VARCHAR(10)
)
BEGIN
    DECLARE v_role VARCHAR(10);
    DECLARE v_sqlstate CHAR(5) DEFAULT '00000';
    DECLARE v_message TEXT DEFAULT '';

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        GET DIAGNOSTICS CONDITION 1
            v_sqlstate = RETURNED_SQLSTATE,
            v_message = MESSAGE_TEXT;
        SELECT 'ERROR' AS result,
               v_sqlstate AS sqlstate_code,
               v_message AS message;
    END;

    SET v_role = LOWER(COALESCE(NULLIF(TRIM(p_role), ''), 'all'));

    IF p_user_id IS NULL OR p_user_id <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A valid user ID is required.';
    END IF;

    IF v_role NOT IN ('all', 'buyer', 'seller') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Invalid role. Use all, buyer, or seller.';
    END IF;

    SELECT *
    FROM vw_marketplace_transaction_history
    WHERE (
        v_role = 'all'
        AND (buyer_user_id = p_user_id OR seller_user_id = p_user_id)
    )
       OR (v_role = 'buyer' AND buyer_user_id = p_user_id)
       OR (v_role = 'seller' AND seller_user_id = p_user_id)
    ORDER BY created_at DESC, transaction_id DESC;
END//

-- Retrieves the marketplace summary for one seller account.
DROP PROCEDURE IF EXISTS sp_get_seller_marketplace_summary//
CREATE PROCEDURE sp_get_seller_marketplace_summary(
    IN p_seller_user_id INT
)
BEGIN
    DECLARE v_sqlstate CHAR(5) DEFAULT '00000';
    DECLARE v_message TEXT DEFAULT '';

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        GET DIAGNOSTICS CONDITION 1
            v_sqlstate = RETURNED_SQLSTATE,
            v_message = MESSAGE_TEXT;
        SELECT 'ERROR' AS result,
               v_sqlstate AS sqlstate_code,
               v_message AS message;
    END;

    IF p_seller_user_id IS NULL OR p_seller_user_id <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A valid seller user ID is required.';
    END IF;

    SELECT *
    FROM vw_seller_marketplace_summary
    WHERE user_id = p_seller_user_id;
END//

-- Retrieves marketplace reports waiting for moderator review.
DROP PROCEDURE IF EXISTS sp_get_pending_marketplace_reports//
CREATE PROCEDURE sp_get_pending_marketplace_reports()
BEGIN
    DECLARE v_sqlstate CHAR(5) DEFAULT '00000';
    DECLARE v_message TEXT DEFAULT '';

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        GET DIAGNOSTICS CONDITION 1
            v_sqlstate = RETURNED_SQLSTATE,
            v_message = MESSAGE_TEXT;
        SELECT 'ERROR' AS result,
               v_sqlstate AS sqlstate_code,
               v_message AS message;
    END;

    SELECT *
    FROM vw_pending_marketplace_reports
    ORDER BY created_at ASC, report_id ASC;
END//

DELIMITER ;

-- =========================================================
-- SAMPLE CALLS
-- =========================================================

-- Search the newest approved listings.
-- CALL sp_search_approved_listings(NULL, NULL, NULL, NULL, NULL, 20, 0);

-- Search for books with prices up to PHP 500.
-- CALL sp_search_approved_listings(NULL, 'Books', 'Selling', 0.00, 500.00, 20, 0);

-- Count a seller's listings.
-- CALL sp_count_seller_listings(2, @total, @approved, @pending, @rejected);
-- SELECT @total, @approved, @pending, @rejected;

-- Retrieve one approved listing.
-- CALL sp_get_approved_listing(1);

-- Retrieve a user's transactions.
-- CALL sp_get_user_transactions(2, 'all');

-- Retrieve a seller dashboard summary.
-- CALL sp_get_seller_marketplace_summary(2);

-- Retrieve reports awaiting review.
-- CALL sp_get_pending_marketplace_reports();

-- Query the views directly.
-- SELECT * FROM vw_approved_marketplace_listings;
-- SELECT * FROM vw_seller_marketplace_summary;
-- SELECT * FROM vw_marketplace_transaction_history;
-- SELECT * FROM vw_pending_marketplace_reports;
