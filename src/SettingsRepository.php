<?php

declare(strict_types=1);

namespace App;

use PDO;

final class SettingsRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM settings WHERE id = 1');
        $settings = $stmt->fetch();

        return $settings ?: [];
    }

    public function update(array $data): void
    {
        $allowed = [
            'bot_token',
            'congrats_text',
            'congrats_image_path',
            'selected_chat_id',
            'admin_password_hash',
            'last_update_id',
            'last_birthday_send_date',
        ];
        $parts = [];
        $params = [];

        foreach ($allowed as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }

            $parts[] = sprintf('%s = :%s', $field, $field);
            $params[$field] = $data[$field];
        }

        if ($parts === []) {
            return;
        }

        $sql = sprintf('UPDATE settings SET %s, updated_at = NOW() WHERE id = 1', implode(', ', $parts));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }
}
