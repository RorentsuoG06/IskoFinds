CREATE TABLE IF NOT EXISTS users (
    user_id SERIAL PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    course VARCHAR(150),
    year_level VARCHAR(30),
    contact_info VARCHAR(100),
    bio VARCHAR(255),
    avatar_path VARCHAR(255),
    is_admin BOOLEAN NOT NULL DEFAULT FALSE,
    is_suspended BOOLEAN NOT NULL DEFAULT FALSE,
    suspended_reason VARCHAR(500),
    suspended_at TIMESTAMP,
    warning_count INTEGER NOT NULL DEFAULT 0,
    nexconn_user_id CHAR(32) UNIQUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS auth_otps (
    otp_id SERIAL PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    purpose VARCHAR(20) NOT NULL CHECK (purpose IN ('register', 'password_reset', 'login')),
    otp_hash VARCHAR(255) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    attempts INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_auth_otps_email_purpose_created
    ON auth_otps (email, purpose, created_at);

CREATE TABLE IF NOT EXISTS remember_tokens (
    selector CHAR(32) PRIMARY KEY,
    token_hash CHAR(64) NOT NULL,
    user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_remember_tokens_user ON remember_tokens (user_id);
CREATE INDEX IF NOT EXISTS idx_remember_tokens_expiry ON remember_tokens (expires_at);

CREATE TABLE IF NOT EXISTS php_sessions (
    session_id VARCHAR(128) PRIMARY KEY,
    payload TEXT NOT NULL,
    expires_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_php_sessions_expires_at ON php_sessions (expires_at);

CREATE TABLE IF NOT EXISTS inquiries (
    inquiry_id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    subject VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Lookup tables 
CREATE TABLE IF NOT EXISTS listing_categories (
    category_id SERIAL PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS listing_conditions (
    condition_id SERIAL PRIMARY KEY,
    name VARCHAR(20) NOT NULL UNIQUE
);
 
CREATE TABLE IF NOT EXISTS transaction_types (
    transaction_type_id SERIAL PRIMARY KEY,
    name VARCHAR(20) NOT NULL UNIQUE
);

INSERT INTO listing_categories (name) VALUES
    ('Books'), ('Uniforms'), ('Electronics'), ('School Supplies'), ('Others')
ON CONFLICT (name) DO NOTHING;

INSERT INTO listing_conditions (name) VALUES
    ('New'), ('Like New'), ('Good'), ('Fair')
ON CONFLICT (name) DO NOTHING;

INSERT INTO transaction_types (name) VALUES
    ('Selling'), ('Trading'), ('Renting'), ('Borrowing')
ON CONFLICT (name) DO NOTHING;

CREATE TABLE IF NOT EXISTS marketplace_listings (
    listing_id SERIAL PRIMARY KEY,
    seller_user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    category_id INTEGER NOT NULL REFERENCES listing_categories(category_id),
    condition_id INTEGER NOT NULL REFERENCES listing_conditions(condition_id),
    transaction_type_id INTEGER NOT NULL REFERENCES transaction_types(transaction_type_id),
    name VARCHAR(120) NOT NULL,
    price NUMERIC(10, 2) NOT NULL,
    description TEXT NOT NULL,
    approval_status VARCHAR(20) NOT NULL DEFAULT 'pending'
        CHECK (approval_status IN ('pending', 'approved', 'rejected')),
    approval_note VARCHAR(500),
    reviewed_by_user_id INTEGER REFERENCES users(user_id) ON DELETE SET NULL,
    reviewed_at TIMESTAMP,
    view_count INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
ALTER TABLE marketplace_listings
    ADD COLUMN IF NOT EXISTS view_count INTEGER NOT NULL DEFAULT 0;
CREATE INDEX IF NOT EXISTS idx_marketplace_listings_created ON marketplace_listings (created_at);
CREATE INDEX IF NOT EXISTS idx_marketplace_listings_seller ON marketplace_listings (seller_user_id);
CREATE INDEX IF NOT EXISTS idx_marketplace_listings_category_id ON marketplace_listings (category_id);
CREATE INDEX IF NOT EXISTS idx_marketplace_listings_condition_id ON marketplace_listings (condition_id);
CREATE INDEX IF NOT EXISTS idx_marketplace_listings_tx_type_id ON marketplace_listings (transaction_type_id);
CREATE INDEX IF NOT EXISTS idx_marketplace_listings_approval_created ON marketplace_listings (approval_status, created_at DESC);

CREATE TABLE IF NOT EXISTS marketplace_listing_images (
    image_id SERIAL PRIMARY KEY,
    listing_id INTEGER NOT NULL REFERENCES marketplace_listings(listing_id) ON DELETE CASCADE,
    image_path VARCHAR(255) NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_marketplace_listing_images_listing
    ON marketplace_listing_images (listing_id, sort_order);

CREATE TABLE IF NOT EXISTS marketplace_transactions (
    transaction_id BIGSERIAL PRIMARY KEY,
    listing_id INTEGER REFERENCES marketplace_listings(listing_id) ON DELETE SET NULL,
    listing_name_snapshot VARCHAR(120) NOT NULL,
    listing_image_snapshot VARCHAR(255) NOT NULL,
    transaction_type VARCHAR(20) NOT NULL
        CHECK (transaction_type IN ('Selling', 'Trading', 'Renting', 'Borrowing')),
    price_snapshot NUMERIC(10, 2) NOT NULL,
    buyer_user_id INTEGER REFERENCES users(user_id) ON DELETE SET NULL,
    buyer_name_snapshot VARCHAR(100) NOT NULL,
    buyer_username_snapshot VARCHAR(50) NOT NULL,
    seller_user_id INTEGER REFERENCES users(user_id) ON DELETE SET NULL,
    seller_name_snapshot VARCHAR(100) NOT NULL,
    seller_username_snapshot VARCHAR(50) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'accepted', 'declined', 'cancelled', 'completed')),
    buyer_confirmed_at TIMESTAMP,
    seller_confirmed_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    accepted_at TIMESTAMP,
    completed_at TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_marketplace_transactions_buyer_created
    ON marketplace_transactions (buyer_user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_marketplace_transactions_seller_created
    ON marketplace_transactions (seller_user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_marketplace_transactions_listing_status
    ON marketplace_transactions (listing_id, status);

CREATE TABLE IF NOT EXISTS marketplace_comments (
    comment_id BIGSERIAL PRIMARY KEY,
    listing_id INTEGER NOT NULL REFERENCES marketplace_listings(listing_id) ON DELETE CASCADE,
    parent_comment_id BIGINT REFERENCES marketplace_comments(comment_id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    comment_text TEXT NOT NULL,
    image_path VARCHAR(255),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_marketplace_comments_listing
    ON marketplace_comments (listing_id, created_at);
CREATE INDEX IF NOT EXISTS idx_marketplace_comments_parent
    ON marketplace_comments (listing_id, parent_comment_id, created_at);

CREATE TABLE IF NOT EXISTS marketplace_seller_ratings (
    rating_id BIGSERIAL PRIMARY KEY,
    seller_user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    rater_user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    transaction_id BIGINT REFERENCES marketplace_transactions(transaction_id) ON DELETE SET NULL,
    rating SMALLINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    review_text VARCHAR(500),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_marketplace_seller_rater UNIQUE (seller_user_id, rater_user_id)
);
CREATE INDEX IF NOT EXISTS idx_marketplace_seller_ratings_seller
    ON marketplace_seller_ratings (seller_user_id, created_at);
CREATE INDEX IF NOT EXISTS idx_marketplace_seller_ratings_tx
    ON marketplace_seller_ratings (transaction_id);

CREATE TABLE IF NOT EXISTS marketplace_reports (
    report_id BIGSERIAL PRIMARY KEY,
    reporter_user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    listing_id INTEGER REFERENCES marketplace_listings(listing_id) ON DELETE SET NULL,
    reported_user_id INTEGER REFERENCES users(user_id) ON DELETE SET NULL,
    target_type VARCHAR(20) NOT NULL CHECK (target_type IN ('listing', 'seller')),
    listing_name_snapshot VARCHAR(120) NOT NULL,
    reported_username_snapshot VARCHAR(50) NOT NULL,
    reason VARCHAR(50) NOT NULL,
    details TEXT,
    status VARCHAR(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'reviewed', 'dismissed', 'actioned')),
    moderator_user_id INTEGER REFERENCES users(user_id) ON DELETE SET NULL,
    moderator_note TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP,
    CONSTRAINT uq_marketplace_reporter_listing_target
        UNIQUE (reporter_user_id, listing_id, target_type)
);
CREATE INDEX IF NOT EXISTS idx_marketplace_reports_status_created
    ON marketplace_reports (status, created_at);
CREATE INDEX IF NOT EXISTS idx_marketplace_reports_listing ON marketplace_reports (listing_id);
CREATE INDEX IF NOT EXISTS idx_marketplace_reports_user ON marketplace_reports (reported_user_id);

CREATE TABLE IF NOT EXISTS chat_user_blocks (
    block_id BIGSERIAL PRIMARY KEY,
    blocker_user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    blocked_user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    reason VARCHAR(255),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_chat_user_blocks_pair
    ON chat_user_blocks (blocker_user_id, blocked_user_id);
CREATE INDEX IF NOT EXISTS idx_chat_user_blocks_blocked
    ON chat_user_blocks (blocked_user_id);

CREATE TABLE IF NOT EXISTS chat_flagged_messages (
    flag_id BIGSERIAL PRIMARY KEY,
    sender_user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    recipient_user_id INTEGER REFERENCES users(user_id) ON DELETE SET NULL,
    channel_id VARCHAR(128),
    message_text TEXT NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'medium',
    direction VARCHAR(20) NOT NULL DEFAULT 'outgoing',
    was_blocked BOOLEAN NOT NULL DEFAULT FALSE,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    moderator_user_id INTEGER REFERENCES users(user_id) ON DELETE SET NULL,
    moderator_note TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_chat_flagged_status_created
    ON chat_flagged_messages (status, created_at);
CREATE INDEX IF NOT EXISTS idx_chat_flagged_sender
    ON chat_flagged_messages (sender_user_id, created_at);

CREATE TABLE IF NOT EXISTS moderation_keywords (
    keyword_id SERIAL PRIMARY KEY,
    keyword VARCHAR(100) NOT NULL UNIQUE,
    severity VARCHAR(20) NOT NULL DEFAULT 'medium'
        CHECK (severity IN ('low', 'medium', 'high'))
);

INSERT INTO moderation_keywords (keyword, severity)
VALUES
    ('putangina', 'high'), ('putang ina', 'high'), ('putanginamo', 'high'), ('putang ina mo', 'high'),
    ('tangina', 'high'), ('tang ina', 'high'), ('tanginamo', 'high'), ('tangina mo', 'high'),
    ('kingina', 'high'), ('king ina', 'high'), ('pota', 'high'), ('puta', 'high'),
    ('punyeta', 'high'), ('pakingshet', 'high'), ('hayop ka', 'high'), ('mamatay ka na', 'high'),
    ('fuck', 'high'), ('fucker', 'high'), ('fucking', 'high'), ('motherfucker', 'high'),
    ('stfu', 'high'), ('cunt', 'high'), ('kill yourself', 'high'), ('kys', 'high'),
    ('go die', 'high'), ('rape', 'high'), ('nigger', 'high'), ('nigga', 'high'),
    ('faggot', 'high'), ('retard', 'high'), ('shabu', 'high'), ('marijuana', 'high'),
    ('weed', 'high'), ('cocaine', 'high'), ('ecstasy', 'high'), ('illegal drugs', 'high'),
    ('gun for sale', 'high'), ('firearm', 'high'), ('fake id', 'high'), ('fake diploma', 'high'),
    ('fake receipt', 'high'), ('stolen phone', 'high'), ('stolen item', 'high'),
    ('carding', 'high'), ('hacked account', 'high'), ('phishing', 'high'),
    ('gago', 'medium'), ('gagu', 'medium'), ('tanga', 'medium'), ('bobo', 'medium'),
    ('bubu', 'medium'), ('ulol', 'medium'), ('olol', 'medium'), ('tarantado', 'medium'),
    ('pakyu', 'medium'), ('pak you', 'medium'), ('kupal', 'medium'), ('hinayupak', 'medium'),
    ('ungas', 'medium'), ('ogag', 'medium'), ('inutil', 'medium'), ('siraulo', 'medium'),
    ('bwisit', 'medium'), ('buwisit', 'medium'), ('peste', 'medium'), ('leche', 'medium'),
    ('walanghiya', 'medium'), ('walang hiya', 'medium'), ('lintik', 'medium'), ('hudas', 'medium'),
    ('mangmang', 'medium'), ('epal', 'medium'), ('bugok', 'medium'), ('engot', 'medium'),
    ('shunga', 'medium'), ('tonta', 'medium'), ('tonto', 'medium'), ('malandi', 'medium'),
    ('pokpok', 'medium'), ('kantot', 'medium'), ('iyot', 'medium'), ('tite', 'medium'),
    ('puke', 'medium'), ('jakol', 'medium'), ('libog', 'medium'), ('bastos', 'medium'),
    ('shit', 'medium'), ('bullshit', 'medium'), ('bitch', 'medium'), ('asshole', 'medium'),
    ('bastard', 'medium'), ('dick', 'medium'), ('pussy', 'medium'), ('slut', 'medium'),
    ('whore', 'medium'), ('idiot', 'medium'), ('moron', 'medium'), ('stupid', 'medium'),
    ('dumbass', 'medium'), ('jackass', 'medium'), ('dipshit', 'medium'), ('loser', 'medium'),
    ('wtf', 'medium'), ('horny', 'medium'), ('nudes', 'medium'), ('send nudes', 'medium'),
    ('sext', 'medium'), ('exam leakage', 'medium'), ('answer key for sale', 'medium'),
    ('ghostwriting', 'medium'), ('do my exam', 'medium'), ('take my exam', 'medium'),
    ('scam', 'low'), ('scammer', 'low'), ('scamming', 'low'), ('budol', 'low'),
    ('manloloko', 'low'), ('bogus buyer', 'low'), ('bogus seller', 'low'),
    ('joy miner', 'low'), ('joy reserver', 'low'), ('fake proof', 'low'),
    ('edited receipt', 'low'), ('peke', 'low'), ('fake item', 'low'), ('replica', 'low'),
    ('send first', 'low'), ('gcash first', 'low'), ('maya first', 'low'),
    ('paymaya first', 'low'), ('pay first', 'low'), ('payment first', 'low'),
    ('downpayment first', 'low'), ('dp first', 'low'), ('deposit first', 'low'),
    ('bank transfer first', 'low'), ('wire transfer', 'low'), ('western union', 'low'),
    ('crypto', 'low'), ('bitcoin', 'low'), ('usdt', 'low'), ('double your money', 'low'),
    ('easy money', 'low'), ('loan shark', 'low'), ('pautang', 'low'),
    ('telegram', 'low'), ('whatsapp', 'low'), ('viber', 'low'),
    ('click this link', 'low'), ('free load', 'low'), ('free gcash', 'low'),
    ('otp code', 'low'), ('send otp', 'low'), ('share otp', 'low'),
    ('send password', 'low'), ('pin code', 'low'), ('cvv', 'low')
ON CONFLICT (keyword) DO NOTHING;

CREATE TABLE IF NOT EXISTS chat_flag_keywords (
    flag_id BIGINT NOT NULL REFERENCES chat_flagged_messages(flag_id) ON DELETE CASCADE,
    keyword_id INTEGER NOT NULL REFERENCES moderation_keywords(keyword_id) ON DELETE CASCADE,
    PRIMARY KEY (flag_id, keyword_id)
);
CREATE INDEX IF NOT EXISTS idx_chat_flag_keywords_keyword
    ON chat_flag_keywords (keyword_id);

CREATE TABLE IF NOT EXISTS forum_posts (
    post_id BIGSERIAL PRIMARY KEY,
    author_user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    category_id INTEGER NOT NULL REFERENCES listing_categories(category_id),
    transaction_type_id INTEGER NOT NULL REFERENCES transaction_types(transaction_type_id),
    title VARCHAR(150) NOT NULL,
    body TEXT NOT NULL,
    budget NUMERIC(10, 2),
    status VARCHAR(20) NOT NULL DEFAULT 'open'
        CHECK (status IN ('open', 'fulfilled', 'closed')),
    approval_status VARCHAR(20) NOT NULL DEFAULT 'pending'
        CHECK (approval_status IN ('pending', 'approved', 'rejected')),
    approval_note VARCHAR(500),
    reviewed_by_user_id INTEGER REFERENCES users(user_id) ON DELETE SET NULL,
    reviewed_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_forum_posts_status_created ON forum_posts (status, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_forum_posts_category_created ON forum_posts (category_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_forum_posts_author_created ON forum_posts (author_user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_forum_posts_approval_created ON forum_posts (approval_status, created_at DESC);

CREATE TABLE IF NOT EXISTS forum_comments (
    comment_id BIGSERIAL PRIMARY KEY,
    post_id BIGINT NOT NULL REFERENCES forum_posts(post_id) ON DELETE CASCADE,
    author_user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    attached_listing_id INTEGER REFERENCES marketplace_listings(listing_id) ON DELETE SET NULL,
    offer_price NUMERIC(10, 2),
    comment_text TEXT NOT NULL,
    image_path VARCHAR(255),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_forum_comments_post_created ON forum_comments (post_id, created_at ASC);
CREATE INDEX IF NOT EXISTS idx_forum_comments_listing ON forum_comments (attached_listing_id);

CREATE TABLE IF NOT EXISTS user_notifications (
    notification_id BIGSERIAL PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    type VARCHAR(50) NOT NULL,
    title VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    link_url VARCHAR(255),
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_user_notifications_user_unread_created
    ON user_notifications (user_id, is_read, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_user_notifications_user_created
    ON user_notifications (user_id, created_at DESC);

CREATE OR REPLACE FUNCTION pupmarket_set_updated_at()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS marketplace_seller_ratings_set_updated_at ON marketplace_seller_ratings;
CREATE TRIGGER marketplace_seller_ratings_set_updated_at
    BEFORE UPDATE ON marketplace_seller_ratings
    FOR EACH ROW EXECUTE FUNCTION pupmarket_set_updated_at();

DROP TRIGGER IF EXISTS marketplace_reports_set_updated_at ON marketplace_reports;
CREATE TRIGGER marketplace_reports_set_updated_at
    BEFORE UPDATE ON marketplace_reports
    FOR EACH ROW EXECUTE FUNCTION pupmarket_set_updated_at();

DROP TRIGGER IF EXISTS marketplace_transactions_set_updated_at ON marketplace_transactions;
CREATE TRIGGER marketplace_transactions_set_updated_at
    BEFORE UPDATE ON marketplace_transactions
    FOR EACH ROW EXECUTE FUNCTION pupmarket_set_updated_at();

DROP TRIGGER IF EXISTS chat_flagged_messages_set_updated_at ON chat_flagged_messages;
CREATE TRIGGER chat_flagged_messages_set_updated_at
    BEFORE UPDATE ON chat_flagged_messages
    FOR EACH ROW EXECUTE FUNCTION pupmarket_set_updated_at();

DROP TRIGGER IF EXISTS forum_posts_set_updated_at ON forum_posts;
CREATE TRIGGER forum_posts_set_updated_at
    BEFORE UPDATE ON forum_posts
    FOR EACH ROW EXECUTE FUNCTION pupmarket_set_updated_at();

-- ============================================================================
-- LISTING VIEWS & TRANSACTION AUDIT LOG TABLES
-- ============================================================================

CREATE TABLE IF NOT EXISTS listing_views (
    view_id BIGSERIAL PRIMARY KEY,
    listing_id INTEGER NOT NULL REFERENCES marketplace_listings(listing_id) ON DELETE CASCADE,
    viewer_user_id INTEGER REFERENCES users(user_id) ON DELETE SET NULL,
    viewed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_listing_views_listing_viewed
    ON listing_views (listing_id, viewed_at DESC);

CREATE TABLE IF NOT EXISTS transaction_status_logs (
    log_id BIGSERIAL PRIMARY KEY,
    transaction_id BIGINT NOT NULL REFERENCES marketplace_transactions(transaction_id) ON DELETE CASCADE,
    old_status VARCHAR(20),
    new_status VARCHAR(20) NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_transaction_status_logs_tx
    ON transaction_status_logs (transaction_id, changed_at DESC);

-- ============================================================================
-- DATABASE VIEWS
-- ============================================================================

CREATE OR REPLACE VIEW vw_marketplace_listings_catalog AS
SELECT
    l.listing_id,
    l.seller_user_id,
    l.name,
    l.price,
    l.description,
    l.approval_status,
    l.approval_note,
    l.reviewed_by_user_id,
    l.reviewed_at,
    l.view_count,
    l.created_at,
    c.category_id,
    c.name AS category,
    cond.condition_id,
    cond.name AS item_condition,
    tt.transaction_type_id,
    tt.name AS transaction_type,
    u.full_name AS seller,
    u.username AS seller_username,
    u.avatar_path AS seller_avatar,
    u.nexconn_user_id AS seller_nexconn_id,
    COALESCE(
        (
            SELECT i.image_path
            FROM marketplace_listing_images i
            WHERE i.listing_id = l.listing_id
            ORDER BY i.sort_order ASC, i.image_id ASC
            LIMIT 1
        ),
        'images/no-image.jpg'
    ) AS image_path
FROM marketplace_listings l
INNER JOIN users u ON u.user_id = l.seller_user_id
INNER JOIN listing_categories c ON c.category_id = l.category_id
INNER JOIN listing_conditions cond ON cond.condition_id = l.condition_id
INNER JOIN transaction_types tt ON tt.transaction_type_id = l.transaction_type_id;

CREATE OR REPLACE VIEW vw_seller_rating_summary AS
SELECT
    r.seller_user_id,
    COUNT(*) AS rating_count,
    ROUND(AVG(r.rating)::NUMERIC, 2) AS avg_rating,
    MAX(r.updated_at) AS last_rated_at
FROM marketplace_seller_ratings r
GROUP BY r.seller_user_id;

CREATE OR REPLACE VIEW vw_admin_dashboard_overview AS
SELECT
    (SELECT COUNT(*) FROM users) AS users_total,
    (SELECT COUNT(*) FROM users WHERE is_admin = TRUE) AS admins_total,
    (SELECT COUNT(*) FROM marketplace_listings) AS listings_total,
    (SELECT COUNT(*) FROM marketplace_listings WHERE approval_status = 'approved') AS listings_approved,
    (SELECT COUNT(*) FROM marketplace_listings WHERE approval_status = 'pending') AS listings_pending,
    (SELECT COUNT(*) FROM marketplace_listings WHERE approval_status = 'rejected') AS listings_rejected,
    (SELECT COALESCE(SUM(price), 0) FROM marketplace_listings WHERE approval_status = 'approved') AS listings_value,
    (SELECT COALESCE(SUM(view_count), 0) FROM marketplace_listings) AS total_listing_views,
    (SELECT COUNT(*) FROM marketplace_transactions) AS tx_total,
    (SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'pending') AS tx_pending,
    (SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'accepted') AS tx_accepted,
    (SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'declined') AS tx_declined,
    (SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'completed') AS tx_completed,
    (SELECT COUNT(*) FROM marketplace_transactions WHERE status = 'cancelled') AS tx_cancelled,
    (SELECT COALESCE(SUM(price_snapshot), 0) FROM marketplace_transactions WHERE status = 'completed') AS tx_volume,
    (SELECT COUNT(*) FROM marketplace_reports WHERE status = 'pending') AS pending_reports,
    (SELECT COUNT(*) FROM chat_flagged_messages WHERE status = 'pending') AS pending_chat_flags;

-- ============================================================================
-- TRIGGERS & TRIGGER FUNCTIONS
-- ============================================================================

CREATE OR REPLACE FUNCTION fn_increment_listing_view_count()
RETURNS TRIGGER AS $$
BEGIN
    UPDATE marketplace_listings
    SET view_count = view_count + 1
    WHERE listing_id = NEW.listing_id;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_listing_views_increment_count ON listing_views;
CREATE TRIGGER trg_listing_views_increment_count
    AFTER INSERT ON listing_views
    FOR EACH ROW EXECUTE FUNCTION fn_increment_listing_view_count();

CREATE OR REPLACE FUNCTION fn_validate_listing_before_save()
RETURNS TRIGGER AS $$
BEGIN
    IF NEW.name IS NULL OR BTRIM(NEW.name) = '' THEN
        RAISE EXCEPTION 'Listing name cannot be empty.' USING ERRCODE = 'check_violation';
    END IF;

    IF NEW.price IS NULL OR NEW.price < 0 THEN
        RAISE EXCEPTION 'Listing price cannot be negative.' USING ERRCODE = 'check_violation';
    END IF;

    IF NEW.approval_status = 'rejected' AND (NEW.approval_note IS NULL OR BTRIM(NEW.approval_note) = '') THEN
        RAISE EXCEPTION 'A rejection note is required when rejecting a listing.' USING ERRCODE = 'check_violation';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_marketplace_listings_validate_before_save ON marketplace_listings;
CREATE TRIGGER trg_marketplace_listings_validate_before_save
    BEFORE INSERT OR UPDATE ON marketplace_listings
    FOR EACH ROW EXECUTE FUNCTION fn_validate_listing_before_save();

CREATE OR REPLACE FUNCTION fn_log_transaction_status_change()
RETURNS TRIGGER AS $$
BEGIN
    IF OLD.status IS DISTINCT FROM NEW.status THEN
        INSERT INTO transaction_status_logs (transaction_id, old_status, new_status)
        VALUES (NEW.transaction_id, OLD.status, NEW.status);
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_marketplace_transactions_status_audit ON marketplace_transactions;
CREATE TRIGGER trg_marketplace_transactions_status_audit
    AFTER UPDATE ON marketplace_transactions
    FOR EACH ROW EXECUTE FUNCTION fn_log_transaction_status_change();

-- ============================================================================
-- STORED PROCEDURES WITH EXCEPTION HANDLING
-- ============================================================================

CREATE OR REPLACE PROCEDURE sp_record_listing_view(
    p_listing_id INTEGER,
    p_viewer_user_id INTEGER DEFAULT NULL
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_exists INTEGER;
BEGIN
    SELECT 1 INTO v_exists
    FROM marketplace_listings
    WHERE listing_id = p_listing_id;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Listing % does not exist.', p_listing_id USING ERRCODE = 'no_data_found';
    END IF;

    -- Inserting into listing_views fires trg_listing_views_increment_count
    INSERT INTO listing_views (listing_id, viewer_user_id)
    VALUES (p_listing_id, p_viewer_user_id);

EXCEPTION
    WHEN no_data_found THEN
        RAISE EXCEPTION 'Listing % not found.', p_listing_id;
    WHEN foreign_key_violation THEN
        RAISE EXCEPTION 'Invalid listing or viewer reference for listing view.';
    WHEN OTHERS THEN
        RAISE EXCEPTION 'Failed to record listing view: %', SQLERRM;
END;
$$;

DROP PROCEDURE IF EXISTS sp_submit_seller_rating(INTEGER, INTEGER, BIGINT, SMALLINT, VARCHAR);
CREATE OR REPLACE PROCEDURE sp_submit_seller_rating(
    p_seller_user_id INTEGER,
    p_rater_user_id INTEGER,
    p_transaction_id BIGINT,
    p_rating INTEGER,
    p_review_text VARCHAR DEFAULT NULL
)
LANGUAGE plpgsql
AS $$
BEGIN
    IF p_seller_user_id = p_rater_user_id THEN
        RAISE EXCEPTION 'You cannot rate yourself.' USING ERRCODE = 'check_violation';
    END IF;

    IF p_rating < 1 OR p_rating > 5 THEN
        RAISE EXCEPTION 'Rating must be between 1 and 5.' USING ERRCODE = 'check_violation';
    END IF;

    INSERT INTO marketplace_seller_ratings (
        seller_user_id,
        rater_user_id,
        transaction_id,
        rating,
        review_text
    )
    VALUES (
        p_seller_user_id,
        p_rater_user_id,
        p_transaction_id,
        p_rating::SMALLINT,
        NULLIF(BTRIM(COALESCE(p_review_text, '')), '')
    )
    ON CONFLICT (seller_user_id, rater_user_id) DO UPDATE SET
        transaction_id = EXCLUDED.transaction_id,
        rating = EXCLUDED.rating,
        review_text = EXCLUDED.review_text,
        updated_at = CURRENT_TIMESTAMP;

EXCEPTION
    WHEN foreign_key_violation THEN
        RAISE EXCEPTION 'Invalid seller, rater, or transaction reference.';
    WHEN check_violation THEN
        RAISE EXCEPTION '%', SQLERRM;
    WHEN OTHERS THEN
        RAISE EXCEPTION 'Unable to save seller rating: %', SQLERRM;
END;
$$;

CREATE OR REPLACE PROCEDURE sp_review_marketplace_listing(
    p_listing_id INTEGER,
    p_reviewer_user_id INTEGER,
    p_approval_status VARCHAR,
    p_approval_note VARCHAR DEFAULT NULL
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_seller_id INTEGER;
    v_listing_name VARCHAR(120);
    v_clean_note VARCHAR(500);
BEGIN
    IF p_approval_status NOT IN ('pending', 'approved', 'rejected') THEN
        RAISE EXCEPTION 'Invalid approval status: %', p_approval_status USING ERRCODE = 'check_violation';
    END IF;

    v_clean_note := NULLIF(LEFT(BTRIM(COALESCE(p_approval_note, '')), 500), '');

    SELECT seller_user_id, name
    INTO STRICT v_seller_id, v_listing_name
    FROM marketplace_listings
    WHERE listing_id = p_listing_id;

    UPDATE marketplace_listings
    SET approval_status = p_approval_status,
        approval_note = v_clean_note,
        reviewed_by_user_id = p_reviewer_user_id,
        reviewed_at = CURRENT_TIMESTAMP
    WHERE listing_id = p_listing_id;

EXCEPTION
    WHEN no_data_found THEN
        RAISE EXCEPTION 'Listing % not found.', p_listing_id;
    WHEN check_violation THEN
        RAISE EXCEPTION '%', SQLERRM;
    WHEN foreign_key_violation THEN
        RAISE EXCEPTION 'Invalid reviewer reference.';
    WHEN OTHERS THEN
        RAISE EXCEPTION 'Listing review failed: %', SQLERRM;
END;
$$;
