-- Listing approval workflow columns for Supabase / PostgreSQL (non-destructive).
-- Existing listings are backfilled as 'approved'; all newly inserted listings default to 'pending'.

BEGIN;

ALTER TABLE public.marketplace_listings
    ADD COLUMN IF NOT EXISTS approval_status VARCHAR(20) NOT NULL DEFAULT 'approved',
    ADD COLUMN IF NOT EXISTS approval_note VARCHAR(500),
    ADD COLUMN IF NOT EXISTS reviewed_by_user_id INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS reviewed_at TIMESTAMP;

ALTER TABLE public.marketplace_listings
    ALTER COLUMN approval_status SET DEFAULT 'pending';

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'chk_marketplace_listings_approval_status'
          AND conrelid = 'public.marketplace_listings'::regclass
    ) THEN
        ALTER TABLE public.marketplace_listings
            ADD CONSTRAINT chk_marketplace_listings_approval_status
            CHECK (approval_status IN ('pending', 'approved', 'rejected'));
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_marketplace_listings_approval_created
    ON public.marketplace_listings (approval_status, created_at DESC);

COMMIT;
