<?php

declare(strict_types=1);

namespace App;

use PDO;

final class ChatRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function upsert(array $chat): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO chats (chat_id, title, type, is_active, created_at, updated_at)
             VALUES (:chat_id, :title, :type, 1, NOW(), NOW())
             ON DUPLICATE KEY UPDATE title = VALUES(title), type = VALUES(type), is_active = 1, updated_at = NOW()'
        );

        $stmt->execute([
            'chat_id' => $chat['id'],
            'title' => $chat['title']
                ?? trim(implode(' ', array_filter([
                    $chat['first_name'] ?? null,
                    $chat['last_name'] ?? null,
                ])))
                ?: ($chat['username'] ?? ('Chat ' . $chat['id'])),
            'type' => $chat['type'] ?? 'unknown',
        ]);
    }

    public function getAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT chat_id, title, type, is_active, updated_at
             FROM chats
             ORDER BY title ASC, chat_id ASC'
        );

        return $stmt->fetchAll();
    }
}
