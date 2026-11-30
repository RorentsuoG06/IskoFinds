-- Upgrade the earlier PUPMarket Supabase schema without dropping existing data.
-- Run in the Supabase SQL Editor after taking a database backup.

DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'email_otps' AND column_name = 'code_hash'
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'email_otps' AND column_name = 'otp_hash'
    ) THEN
        ALTER TABLE public.email_otps RENAME COLUMN code_hash TO otp_hash;
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'password_resets' AND column_name = 'code_hash'
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'password_resets' AND column_name = 'otp_hash'
    ) THEN
        ALTER TABLE public.password_resets RENAME COLUMN code_hash TO otp_hash;
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'inquiries' AND column_name = 'created_at'
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'inquiries' AND column_name = 'submitted_at'
    ) THEN
        ALTER TABLE public.inquiries RENAME COLUMN created_at TO submitted_at;
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'marketplace_reports'
          AND column_name = 'reviewed_by_user_id'
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'marketplace_reports'
          AND column_name = 'moderator_user_id'
    ) THEN
        ALTER TABLE public.marketplace_reports
            RENAME COLUMN reviewed_by_user_id TO moderator_user_id;
    END IF;
END;
$$;

ALTER TABLE public.marketplace_reports
    ADD COLUMN IF NOT EXISTS target_type VARCHAR(20) NOT NULL DEFAULT 'listing',
    ADD COLUMN IF NOT EXISTS listing_name_snapshot VARCHAR(120) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS reported_username_snapshot VARCHAR(50) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS moderator_user_id INTEGER
        REFERENCES public.users(user_id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS moderator_note TEXT,
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;

UPDATE public.marketplace_reports AS report
SET listing_name_snapshot = listing.name
FROM public.marketplace_listings AS listing
WHERE report.listing_id = listing.listing_id
  AND report.listing_name_snapshot = '';

UPDATE public.marketplace_reports AS report
SET reported_username_snapshot = reported_user.username
FROM public.users AS reported_user
WHERE report.reported_user_id = reported_user.user_id
  AND report.reported_username_snapshot = '';

UPDATE public.marketplace_reports AS report
SET reported_username_snapshot = seller.username
FROM public.marketplace_listings AS listing
JOIN public.users AS seller ON seller.user_id = listing.seller_user_id
WHERE report.listing_id = listing.listing_id
  AND report.reported_username_snapshot = '';

CREATE INDEX IF NOT EXISTS idx_marketplace_reports_status_created
    ON public.marketplace_reports (status, created_at);
CREATE INDEX IF NOT EXISTS idx_marketplace_reports_listing
    ON public.marketplace_reports (listing_id);
CREATE INDEX IF NOT EXISTS idx_marketplace_reports_user
    ON public.marketplace_reports (reported_user_id);
DO $$
BEGIN
    IF EXISTS (
        SELECT 1
        FROM public.marketplace_reports
        WHERE listing_id IS NOT NULL
        GROUP BY reporter_user_id, listing_id, target_type
        HAVING COUNT(*) > 1
    ) THEN
        RAISE NOTICE 'Skipped duplicate-report unique index because duplicate rows already exist.';
    ELSE
        CREATE UNIQUE INDEX IF NOT EXISTS uq_marketplace_reporter_listing_target
            ON public.marketplace_reports (reporter_user_id, listing_id, target_type);
    END IF;
END;
$$;

CREATE OR REPLACE FUNCTION public.pupmarket_set_updated_at()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS marketplace_seller_ratings_set_updated_at
    ON public.marketplace_seller_ratings;
CREATE TRIGGER marketplace_seller_ratings_set_updated_at
    BEFORE UPDATE ON public.marketplace_seller_ratings
    FOR EACH ROW EXECUTE FUNCTION public.pupmarket_set_updated_at();

DROP TRIGGER IF EXISTS marketplace_reports_set_updated_at
    ON public.marketplace_reports;
CREATE TRIGGER marketplace_reports_set_updated_at
    BEFORE UPDATE ON public.marketplace_reports
    FOR EACH ROW EXECUTE FUNCTION public.pupmarket_set_updated_at();
