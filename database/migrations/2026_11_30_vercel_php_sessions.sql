-- Serverless PHP session storage for Vercel + Supabase.
-- Run in the Supabase SQL Editor before deploying to Vercel.

CREATE TABLE IF NOT EXISTS public.php_sessions (
    session_id VARCHAR(128) PRIMARY KEY,
    payload TEXT NOT NULL,
    expires_at BIGINT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_php_sessions_expires_at
    ON public.php_sessions (expires_at);
