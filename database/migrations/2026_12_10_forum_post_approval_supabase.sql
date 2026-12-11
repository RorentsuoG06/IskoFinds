-- Forum post approval workflow columns for Supabase / PostgreSQL (non-destructive).
-- Existing forum posts are backfilled as 'approved'; all newly inserted posts default to 'pending'.

BEGIN;

ALTER TABLE public.forum_posts
    ADD COLUMN IF NOT EXISTS approval_status VARCHAR(20) NOT NULL DEFAULT 'approved',
    ADD COLUMN IF NOT EXISTS approval_note VARCHAR(500),
    ADD COLUMN IF NOT EXISTS reviewed_by_user_id INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS reviewed_at TIMESTAMP;

ALTER TABLE public.forum_posts
    ALTER COLUMN approval_status SET DEFAULT 'pending';

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'chk_forum_posts_approval_status'
          AND conrelid = 'public.forum_posts'::regclass
    ) THEN
        ALTER TABLE public.forum_posts
            ADD CONSTRAINT chk_forum_posts_approval_status
            CHECK (approval_status IN ('pending', 'approved', 'rejected'));
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_forum_posts_approval_created
    ON public.forum_posts (approval_status, created_at DESC);

COMMIT;
