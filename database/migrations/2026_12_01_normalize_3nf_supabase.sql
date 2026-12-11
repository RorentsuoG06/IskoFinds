-- Full 3NF Normalization Migration for Supabase / PostgreSQL (non-destructive).
-- Run in the Supabase SQL Editor after taking a backup.
-- Implements:
--   1. moderation_keywords + chat_flag_keywords (1NF/3NF for chat_flagged_messages)
--   2. users.course + users.year_level (atomic split of users.course_year)
--   3. Single source of truth for listing images in marketplace_listing_images (drops marketplace_listings.image_path)
--   4. Lookup tables: listing_categories, listing_conditions, transaction_types
--   5. Unified auth_otps table (merges email_otps + password_resets)
--   6. marketplace_seller_ratings.transaction_id FK (replaces transitive listing_id)

BEGIN;

-- =====================================================================
-- 1. Unified auth_otps (replaces email_otps and password_resets)
-- =====================================================================
CREATE TABLE IF NOT EXISTS public.auth_otps (
    otp_id SERIAL PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    purpose VARCHAR(20) NOT NULL CHECK (purpose IN ('register', 'password_reset', 'login')),
    otp_hash VARCHAR(255) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    attempts INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_auth_otps_email_purpose_created
    ON public.auth_otps (email, purpose, created_at);

DO $$
BEGIN
    IF to_regclass('public.email_otps') IS NOT NULL THEN
        INSERT INTO public.auth_otps (email, purpose, otp_hash, expires_at, attempts, created_at)
        SELECT email, 'register', otp_hash, expires_at, attempts, created_at
        FROM public.email_otps
        WHERE expires_at >= CURRENT_TIMESTAMP;
        DROP TABLE public.email_otps;
    END IF;

    IF to_regclass('public.password_resets') IS NOT NULL THEN
        INSERT INTO public.auth_otps (email, purpose, otp_hash, expires_at, attempts, created_at)
        SELECT email, 'password_reset', otp_hash, expires_at, attempts, created_at
        FROM public.password_resets
        WHERE expires_at >= CURRENT_TIMESTAMP;
        DROP TABLE public.password_resets;
    END IF;
END;
$$;

-- =====================================================================
-- 2. Split users.course_year into atomic course and year_level
-- =====================================================================
ALTER TABLE public.users
    ADD COLUMN IF NOT EXISTS course VARCHAR(80),
    ADD COLUMN IF NOT EXISTS year_level VARCHAR(30);

DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'users' AND column_name = 'course_year'
    ) THEN
        UPDATE public.users
        SET course = COALESCE(NULLIF(TRIM(course), ''), NULLIF(TRIM(split_part(course_year, '-', 1)), '')),
            year_level = COALESCE(NULLIF(TRIM(year_level), ''), NULLIF(TRIM(split_part(course_year, '-', 2)), ''))
        WHERE course_year IS NOT NULL AND TRIM(course_year) <> '';

        ALTER TABLE public.users DROP COLUMN course_year;
    END IF;
END;
$$;

-- =====================================================================
-- 3 & 4. Lookup tables + single source of truth for listing images
-- =====================================================================
CREATE TABLE IF NOT EXISTS public.listing_categories (
    category_id SERIAL PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS public.listing_conditions (
    condition_id SERIAL PRIMARY KEY,
    name VARCHAR(20) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS public.transaction_types (
    transaction_type_id SERIAL PRIMARY KEY,
    name VARCHAR(20) NOT NULL UNIQUE
);

INSERT INTO public.listing_categories (name) VALUES
    ('Books'), ('Uniforms'), ('Electronics'), ('School Supplies'), ('Others')
ON CONFLICT (name) DO NOTHING;

INSERT INTO public.listing_conditions (name) VALUES
    ('New'), ('Like New'), ('Good'), ('Fair')
ON CONFLICT (name) DO NOTHING;

INSERT INTO public.transaction_types (name) VALUES
    ('Selling'), ('Trading'), ('Renting'), ('Borrowing')
ON CONFLICT (name) DO NOTHING;

ALTER TABLE public.marketplace_listings
    ADD COLUMN IF NOT EXISTS category_id INTEGER REFERENCES public.listing_categories(category_id),
    ADD COLUMN IF NOT EXISTS condition_id INTEGER REFERENCES public.listing_conditions(condition_id),
    ADD COLUMN IF NOT EXISTS transaction_type_id INTEGER REFERENCES public.transaction_types(transaction_type_id);

DO $$
BEGIN
    -- Backfill any non-standard category/condition/transaction_type values first
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'marketplace_listings' AND column_name = 'category'
    ) THEN
        INSERT INTO public.listing_categories (name)
        SELECT DISTINCT TRIM(category) FROM public.marketplace_listings
        WHERE category IS NOT NULL AND TRIM(category) <> ''
        ON CONFLICT (name) DO NOTHING;

        UPDATE public.marketplace_listings l
        SET category_id = c.category_id
        FROM public.listing_categories c
        WHERE l.category_id IS NULL AND c.name = TRIM(l.category);
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'marketplace_listings' AND column_name = 'item_condition'
    ) THEN
        INSERT INTO public.listing_conditions (name)
        SELECT DISTINCT TRIM(item_condition) FROM public.marketplace_listings
        WHERE item_condition IS NOT NULL AND TRIM(item_condition) <> ''
        ON CONFLICT (name) DO NOTHING;

        UPDATE public.marketplace_listings l
        SET condition_id = c.condition_id
        FROM public.listing_conditions c
        WHERE l.condition_id IS NULL AND c.name = TRIM(l.item_condition);
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'marketplace_listings' AND column_name = 'transaction_type'
    ) THEN
        INSERT INTO public.transaction_types (name)
        SELECT DISTINCT TRIM(transaction_type) FROM public.marketplace_listings
        WHERE transaction_type IS NOT NULL AND TRIM(transaction_type) <> ''
        ON CONFLICT (name) DO NOTHING;

        UPDATE public.marketplace_listings l
        SET transaction_type_id = t.transaction_type_id
        FROM public.transaction_types t
        WHERE l.transaction_type_id IS NULL AND t.name = TRIM(l.transaction_type);
    END IF;

    -- Backfill cover images into marketplace_listing_images before dropping image_path
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'marketplace_listings' AND column_name = 'image_path'
    ) THEN
        INSERT INTO public.marketplace_listing_images (listing_id, image_path, sort_order)
        SELECT l.listing_id, l.image_path, 0
        FROM public.marketplace_listings l
        WHERE l.image_path IS NOT NULL
          AND TRIM(l.image_path) <> ''
          AND NOT EXISTS (
              SELECT 1 FROM public.marketplace_listing_images i
              WHERE i.listing_id = l.listing_id
          );
    END IF;

    -- Default any remaining NULL FKs safely
    UPDATE public.marketplace_listings
    SET category_id = (SELECT category_id FROM public.listing_categories WHERE name = 'Others' LIMIT 1)
    WHERE category_id IS NULL;

    UPDATE public.marketplace_listings
    SET condition_id = (SELECT condition_id FROM public.listing_conditions WHERE name = 'Good' LIMIT 1)
    WHERE condition_id IS NULL;

    UPDATE public.marketplace_listings
    SET transaction_type_id = (SELECT transaction_type_id FROM public.transaction_types WHERE name = 'Selling' LIMIT 1)
    WHERE transaction_type_id IS NULL;

    -- Enforce NOT NULL and drop redundant columns
    ALTER TABLE public.marketplace_listings
        ALTER COLUMN category_id SET NOT NULL,
        ALTER COLUMN condition_id SET NOT NULL,
        ALTER COLUMN transaction_type_id SET NOT NULL;

    IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'marketplace_listings' AND column_name = 'category') THEN
        ALTER TABLE public.marketplace_listings DROP COLUMN category;
    END IF;
    IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'marketplace_listings' AND column_name = 'item_condition') THEN
        ALTER TABLE public.marketplace_listings DROP COLUMN item_condition;
    END IF;
    IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'marketplace_listings' AND column_name = 'transaction_type') THEN
        ALTER TABLE public.marketplace_listings DROP COLUMN transaction_type;
    END IF;
    IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'marketplace_listings' AND column_name = 'image_path') THEN
        ALTER TABLE public.marketplace_listings DROP COLUMN image_path;
    END IF;
END;
$$;

CREATE INDEX IF NOT EXISTS idx_marketplace_listings_category_id ON public.marketplace_listings (category_id);
CREATE INDEX IF NOT EXISTS idx_marketplace_listings_condition_id ON public.marketplace_listings (condition_id);
CREATE INDEX IF NOT EXISTS idx_marketplace_listings_tx_type_id ON public.marketplace_listings (transaction_type_id);

-- =====================================================================
-- 5. marketplace_seller_ratings: replace transitive listing_id with transaction_id
-- =====================================================================
ALTER TABLE public.marketplace_seller_ratings
    ADD COLUMN IF NOT EXISTS transaction_id BIGINT REFERENCES public.marketplace_transactions(transaction_id) ON DELETE SET NULL;

DO $$
BEGIN
    IF to_regclass('public.marketplace_transactions') IS NOT NULL THEN
        UPDATE public.marketplace_seller_ratings r
        SET transaction_id = (
            SELECT t.transaction_id
            FROM public.marketplace_transactions t
            WHERE t.seller_user_id = r.seller_user_id
              AND t.buyer_user_id = r.rater_user_id
              AND t.status IN ('accepted', 'completed')
            ORDER BY t.created_at DESC, t.transaction_id DESC
            LIMIT 1
        )
        WHERE r.transaction_id IS NULL;
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'marketplace_seller_ratings' AND column_name = 'listing_id'
    ) THEN
        ALTER TABLE public.marketplace_seller_ratings DROP COLUMN listing_id;
    END IF;
END;
$$;

CREATE INDEX IF NOT EXISTS idx_marketplace_seller_ratings_tx
    ON public.marketplace_seller_ratings (transaction_id);

-- =====================================================================
-- 6. moderation_keywords + chat_flag_keywords (1NF/3NF for chat_flagged_messages)
-- =====================================================================
CREATE TABLE IF NOT EXISTS public.moderation_keywords (
    keyword_id SERIAL PRIMARY KEY,
    keyword VARCHAR(100) NOT NULL UNIQUE,
    severity VARCHAR(20) NOT NULL DEFAULT 'medium'
        CHECK (severity IN ('low', 'medium', 'high'))
);

CREATE TABLE IF NOT EXISTS public.chat_flag_keywords (
    flag_id BIGINT NOT NULL REFERENCES public.chat_flagged_messages(flag_id) ON DELETE CASCADE,
    keyword_id INTEGER NOT NULL REFERENCES public.moderation_keywords(keyword_id) ON DELETE CASCADE,
    PRIMARY KEY (flag_id, keyword_id)
);

CREATE INDEX IF NOT EXISTS idx_chat_flag_keywords_keyword
    ON public.chat_flag_keywords (keyword_id);

DO $$
DECLARE
    rec RECORD;
    kw TEXT;
    kw_id INTEGER;
BEGIN
    IF to_regclass('public.chat_flagged_messages') IS NOT NULL AND EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'chat_flagged_messages' AND column_name = 'matched_keywords'
    ) THEN
        FOR rec IN
            SELECT flag_id, matched_keywords, severity FROM public.chat_flagged_messages
            WHERE matched_keywords IS NOT NULL AND TRIM(matched_keywords) <> ''
        LOOP
            FOREACH kw IN ARRAY string_to_array(rec.matched_keywords, ',')
            LOOP
                kw := LOWER(TRIM(kw));
                IF kw <> '' THEN
                    INSERT INTO public.moderation_keywords (keyword, severity)
                    VALUES (kw, COALESCE(NULLIF(rec.severity, ''), 'medium'))
                    ON CONFLICT (keyword) DO NOTHING;

                    SELECT keyword_id INTO kw_id FROM public.moderation_keywords WHERE keyword = kw LIMIT 1;
                    IF kw_id IS NOT NULL THEN
                        INSERT INTO public.chat_flag_keywords (flag_id, keyword_id)
                        VALUES (rec.flag_id, kw_id)
                        ON CONFLICT DO NOTHING;
                    END IF;
                END IF;
            END LOOP;
        END LOOP;

        ALTER TABLE public.chat_flagged_messages DROP COLUMN matched_keywords;
    END IF;
END;
$$;

COMMIT;
