-- Moderation enforcement columns for Supabase / PostgreSQL (non-destructive).
-- Adds account warning count, suspension state, and auto-blocked chat flag marker.

BEGIN;

ALTER TABLE public.users
    ADD COLUMN IF NOT EXISTS is_suspended BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS suspended_reason VARCHAR(500),
    ADD COLUMN IF NOT EXISTS suspended_at TIMESTAMP,
    ADD COLUMN IF NOT EXISTS warning_count INTEGER NOT NULL DEFAULT 0;

ALTER TABLE public.chat_flagged_messages
    ADD COLUMN IF NOT EXISTS was_blocked BOOLEAN NOT NULL DEFAULT FALSE;

CREATE INDEX IF NOT EXISTS idx_users_is_suspended
    ON public.users (is_suspended)
    WHERE is_suspended = TRUE;

COMMIT;
