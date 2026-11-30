-- Chat safety features: user blocking and keyword/profanity auto-flagging.
-- Run in the Supabase SQL Editor.

CREATE TABLE IF NOT EXISTS public.chat_user_blocks (
    block_id BIGSERIAL PRIMARY KEY,
    blocker_user_id INTEGER NOT NULL REFERENCES public.users(user_id) ON DELETE CASCADE,
    blocked_user_id INTEGER NOT NULL REFERENCES public.users(user_id) ON DELETE CASCADE,
    reason VARCHAR(255),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_chat_user_blocks_pair
    ON public.chat_user_blocks (blocker_user_id, blocked_user_id);

CREATE INDEX IF NOT EXISTS idx_chat_user_blocks_blocked
    ON public.chat_user_blocks (blocked_user_id);

CREATE TABLE IF NOT EXISTS public.chat_flagged_messages (
    flag_id BIGSERIAL PRIMARY KEY,
    sender_user_id INTEGER NOT NULL REFERENCES public.users(user_id) ON DELETE CASCADE,
    recipient_user_id INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    channel_id VARCHAR(128),
    message_text TEXT NOT NULL,
    matched_keywords VARCHAR(500) NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'medium',
    direction VARCHAR(20) NOT NULL DEFAULT 'outgoing',
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    moderator_user_id INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    moderator_note TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_chat_flagged_status_created
    ON public.chat_flagged_messages (status, created_at);

CREATE INDEX IF NOT EXISTS idx_chat_flagged_sender
    ON public.chat_flagged_messages (sender_user_id, created_at);

CREATE OR REPLACE FUNCTION public.pupmarket_set_updated_at()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS chat_flagged_messages_set_updated_at
    ON public.chat_flagged_messages;
CREATE TRIGGER chat_flagged_messages_set_updated_at
    BEFORE UPDATE ON public.chat_flagged_messages
    FOR EACH ROW EXECUTE FUNCTION public.pupmarket_set_updated_at();
