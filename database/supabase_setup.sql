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
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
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
