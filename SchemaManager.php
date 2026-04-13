<?php

declare(strict_types=1);

namespace App;

use PDO;

final class SchemaManager
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function migrate(): void
    {
        $this->ensureSettingsRow();
        $this->ensureColumn('settings', 'congrats_image_path', 'ALTER TABLE settings ADD COLUMN congrats_image_path VARCHAR(255) NULL AFTER congrats_text');
        $this->ensureColumn('settings', 'admin_password_hash', 'ALTER TABLE settings MODIFY admin_password_hash VARCHAR(255) NULL');
        $this->ensureColumn('settings', 'last_update_id', 'ALTER TABLE settings ADD COLUMN last_update_id BIGINT NULL AFTER admin_password_hash');
        $this->ensureUserStatesTable();
    }

    private function ensureSettingsRow(): void
    {
        $this->pdo->exec(
            'INSERT INTO settings (id, bot_token, congrats_text, created_at, updated_at)
             VALUES (1, "", "Сегодня день рождения у:\n{users}\n\nПоздравляем! 🎉", NOW(), NOW())
             ON DUPLICATE KEY UPDATE updated_at = updated_at'
        );
    }

    private function ensureColumn(string $table, string $column, string $sql): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
               AND COLUMN_NAME = :column_name'
        );
        $stmt->execute([
            'table_name' => $table,
            'column_name' => $column,
        ]);

        if ((int) $stmt->fetchColumn() === 0) {
            $this->pdo->exec($sql);
        }
    }

    private function ensureUserStatesTable(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS user_states (
                telegram_user_id BIGINT NOT NULL PRIMARY KEY,
                state VARCHAR(50) NOT NULL,
                pending_chat_id BIGINT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }
}
