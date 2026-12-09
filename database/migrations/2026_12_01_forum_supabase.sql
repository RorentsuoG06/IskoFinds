-- Forum ("Looking For") module tables in 3NF for Supabase / PostgreSQL.
-- Run in the Supabase SQL Editor (after 2026_12_01_normalize_3nf_supabase.sql).

CREATE TABLE IF NOT EXISTS public.forum_posts (
    post_id BIGSERIAL PRIMARY KEY,
    author_user_id INTEGER NOT NULL REFERENCES public.users(user_id) ON DELETE CASCADE,
    category_id INTEGER NOT NULL REFERENCES public.listing_categories(category_id),
    transaction_type_id INTEGER NOT NULL REFERENCES public.transaction_types(transaction_type_id),
    title VARCHAR(150) NOT NULL,
    body TEXT NOT NULL,
    budget NUMERIC(10, 2),
    status VARCHAR(20) NOT NULL DEFAULT 'open'
        CHECK (status IN ('open', 'fulfilled', 'closed')),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_forum_posts_status_created
    ON public.forum_posts (status, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_forum_posts_category_created
    ON public.forum_posts (category_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_forum_posts_author_created
    ON public.forum_posts (author_user_id, created_at DESC);

CREATE TABLE IF NOT EXISTS public.forum_comments (
    comment_id BIGSERIAL PRIMARY KEY,
    post_id BIGINT NOT NULL REFERENCES public.forum_posts(post_id) ON DELETE CASCADE,
    author_user_id INTEGER NOT NULL REFERENCES public.users(user_id) ON DELETE CASCADE,
    attached_listing_id INTEGER REFERENCES public.marketplace_listings(listing_id) ON DELETE SET NULL,
    offer_price NUMERIC(10, 2),
    comment_text TEXT NOT NULL,
    image_path VARCHAR(255),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_forum_comments_post_created
    ON public.forum_comments (post_id, created_at ASC);
CREATE INDEX IF NOT EXISTS idx_forum_comments_listing
    ON public.forum_comments (attached_listing_id);

DROP TRIGGER IF EXISTS forum_posts_set_updated_at ON public.forum_posts;
CREATE TRIGGER forum_posts_set_updated_at
    BEFORE UPDATE ON public.forum_posts
    FOR EACH ROW EXECUTE FUNCTION public.pupmarket_set_updated_at();
