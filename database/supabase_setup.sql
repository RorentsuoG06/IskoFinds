-- PostgreSQL schema for PUPMarket / IskoFinds.
-- Run this in the Supabase SQL Editor for a new, empty project.

CREATE TABLE IF NOT EXISTS users (
    user_id SERIAL PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    course_year VARCHAR(100),
    contact_info VARCHAR(100),
    bio VARCHAR(255),
    avatar_path VARCHAR(255),
    is_admin BOOLEAN NOT NULL DEFAULT FALSE,
    nexconn_user_id CHAR(32) UNIQUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS email_otps (
    otp_id SERIAL PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    attempts INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_email_otps_email_created
    ON email_otps (email, created_at);

CREATE TABLE IF NOT EXISTS password_resets (
    reset_id SERIAL PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    attempts INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_password_resets_email_created
    ON password_resets (email, created_at);

CREATE TABLE IF NOT EXISTS remember_tokens (
    selector CHAR(32) PRIMARY KEY,
    token_hash CHAR(64) NOT NULL,
    user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_remember_tokens_user ON remember_tokens (user_id);
CREATE INDEX IF NOT EXISTS idx_remember_tokens_expiry ON remember_tokens (expires_at);

CREATE TABLE IF NOT EXISTS inquiries (
    inquiry_id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    subject VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS marketplace_listings (
    listing_id SERIAL PRIMARY KEY,
    seller_user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    name VARCHAR(120) NOT NULL,
    price NUMERIC(10, 2) NOT NULL,
    transaction_type VARCHAR(20) NOT NULL DEFAULT 'Selling',
    category VARCHAR(50) NOT NULL,
    item_condition VARCHAR(20) NOT NULL,
    description TEXT NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_marketplace_listings_created
    ON marketplace_listings (created_at);
CREATE INDEX IF NOT EXISTS idx_marketplace_listings_seller
    ON marketplace_listings (seller_user_id);
CREATE INDEX IF NOT EXISTS idx_marketplace_listings_tx_type
    ON marketplace_listings (transaction_type);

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

CREATE TABLE IF NOT EXISTS marketplace_listing_images (
    image_id SERIAL PRIMARY KEY,
    listing_id INTEGER NOT NULL REFERENCES marketplace_listings(listing_id) ON DELETE CASCADE,
    image_path VARCHAR(255) NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_marketplace_listing_images_listing
    ON marketplace_listing_images (listing_id, sort_order);

CREATE TABLE IF NOT EXISTS marketplace_comments (
    comment_id BIGSERIAL PRIMARY KEY,
    listing_id INTEGER NOT NULL REFERENCES marketplace_listings(listing_id) ON DELETE CASCADE,
    parent_comment_id BIGINT REFERENCES marketplace_comments(comment_id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    comment_text TEXT NOT NULL,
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
    listing_id INTEGER REFERENCES marketplace_listings(listing_id) ON DELETE SET NULL,
    rating SMALLINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    review_text VARCHAR(500),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_marketplace_seller_rater UNIQUE (seller_user_id, rater_user_id)
);
CREATE INDEX IF NOT EXISTS idx_marketplace_seller_ratings_seller
    ON marketplace_seller_ratings (seller_user_id, created_at);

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
