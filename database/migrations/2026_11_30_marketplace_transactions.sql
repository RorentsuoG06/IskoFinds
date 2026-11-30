-- Marketplace transaction history and receipt snapshots for Supabase/PostgreSQL.
CREATE TABLE IF NOT EXISTS public.marketplace_transactions (
    transaction_id BIGSERIAL PRIMARY KEY,
    listing_id INTEGER REFERENCES public.marketplace_listings(listing_id) ON DELETE SET NULL,
    listing_name_snapshot VARCHAR(120) NOT NULL,
    listing_image_snapshot VARCHAR(255) NOT NULL,
    transaction_type VARCHAR(20) NOT NULL
        CHECK (transaction_type IN ('Selling', 'Trading', 'Renting', 'Borrowing')),
    price_snapshot NUMERIC(10, 2) NOT NULL,
    buyer_user_id INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    buyer_name_snapshot VARCHAR(100) NOT NULL,
    buyer_username_snapshot VARCHAR(50) NOT NULL,
    seller_user_id INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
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
    ON public.marketplace_transactions (buyer_user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_marketplace_transactions_seller_created
    ON public.marketplace_transactions (seller_user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_marketplace_transactions_listing_status
    ON public.marketplace_transactions (listing_id, status);

CREATE OR REPLACE FUNCTION public.pupmarket_set_updated_at()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS marketplace_transactions_set_updated_at
    ON public.marketplace_transactions;
CREATE TRIGGER marketplace_transactions_set_updated_at
    BEFORE UPDATE ON public.marketplace_transactions
    FOR EACH ROW EXECUTE FUNCTION public.pupmarket_set_updated_at();
