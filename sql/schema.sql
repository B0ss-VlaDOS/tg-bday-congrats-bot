CREATE TABLE IF NOT EXISTS settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY DEFAULT 1,
    bot_token VARCHAR(255) NOT NULL,
    congrats_text TEXT NOT NULL,
    congrats_image_path VARCHAR(255) NULL,
    selected_chat_id BIGINT NULL,
    admin_password_hash VARCHAR(255) NULL,
    last_update_id BIGINT NULL,
    last_birthday_send_date DATE NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (id, bot_token, congrats_text, selected_chat_id, admin_password_hash, last_birthday_send_date, created_at, updated_at)
VALUES (
    1,
    '',
    "Сегодня день рождения у:\n{users}\n\nПоздравляем! 🎉",
    NULL,
    NULL,
    NULL,
    NULL,
    NULL,
    NOW(),
    NOW()
)
ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at);

CREATE TABLE IF NOT EXISTS chats (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    chat_id BIGINT NOT NULL,
    title VARCHAR(255) NOT NULL,
    type VARCHAR(50) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uniq_chat_id (chat_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS members (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    chat_id BIGINT NOT NULL,
    telegram_user_id BIGINT NOT NULL,
    first_name VARCHAR(255) NOT NULL,
    last_name VARCHAR(255) NULL,
    username VARCHAR(255) NULL,
    status VARCHAR(50) NOT NULL,
    is_in_chat TINYINT(1) NOT NULL DEFAULT 1,
    birth_day TINYINT UNSIGNED NULL,
    birth_month TINYINT UNSIGNED NULL,
    first_seen_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uniq_chat_member (chat_id, telegram_user_id),
    KEY idx_chat_birth (chat_id, is_in_chat, birth_month, birth_day),
    KEY idx_chat_status (chat_id, is_in_chat, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_states (
    telegram_user_id BIGINT NOT NULL PRIMARY KEY,
    state VARCHAR(50) NOT NULL,
    pending_chat_id BIGINT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS send_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    chat_id BIGINT NOT NULL,
    send_date DATE NOT NULL,
    message_text TEXT NOT NULL,
    status VARCHAR(50) NOT NULL,
    error_text TEXT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uniq_chat_date (chat_id, send_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    level VARCHAR(20) NOT NULL,
    event_type VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    context_json JSON NULL,
    created_at DATETIME NOT NULL,
    KEY idx_created_at (created_at),
    KEY idx_event_type (event_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
