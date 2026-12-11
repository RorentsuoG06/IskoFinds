-- Add optional image attachment support to listing comments and forum comments.
-- Run in the Supabase SQL Editor.

ALTER TABLE public.marketplace_comments
    ADD COLUMN IF NOT EXISTS image_path VARCHAR(255);

ALTER TABLE public.forum_comments
    ADD COLUMN IF NOT EXISTS image_path VARCHAR(255);
