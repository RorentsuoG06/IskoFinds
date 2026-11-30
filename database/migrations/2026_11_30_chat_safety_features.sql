CREATE TABLE IF NOT EXISTS chat_user_blocks (
    block_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    blocker_user_id INT NOT NULL,
    blocked_user_id INT NOT NULL,
    reason VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_chat_user_blocks_pair (blocker_user_id, blocked_user_id),
    INDEX idx_chat_user_blocks_blocked (blocked_user_id),
    CONSTRAINT fk_chat_user_blocks_blocker
        FOREIGN KEY (blocker_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_chat_user_blocks_blocked
        FOREIGN KEY (blocked_user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat_flagged_messages (
    flag_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sender_user_id INT NOT NULL,
    recipient_user_id INT NULL,
    channel_id VARCHAR(128) NULL,
    message_text TEXT NOT NULL,
    matched_keywords VARCHAR(500) NOT NULL,
    severity ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    direction ENUM('outgoing', 'incoming') NOT NULL DEFAULT 'outgoing',
    status ENUM('pending', 'reviewed', 'dismissed', 'actioned') NOT NULL DEFAULT 'pending',
    moderator_user_id INT NULL,
    moderator_note TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    INDEX idx_chat_flagged_status_created (status, created_at),
    INDEX idx_chat_flagged_sender (sender_user_id, created_at),
    CONSTRAINT fk_chat_flagged_sender
        FOREIGN KEY (sender_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_chat_flagged_recipient
        FOREIGN KEY (recipient_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    CONSTRAINT fk_chat_flagged_moderator
        FOREIGN KEY (moderator_user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
