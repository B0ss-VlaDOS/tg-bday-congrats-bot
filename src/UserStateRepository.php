<?php

declare(strict_types=1);

namespace App;

use PDO;

final class UserStateRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function upsert(int|string $telegramUserId, string $state, ?int $pendingChatId = null): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO user_states (telegram_user_id, state, pending_chat_id, created_at, updated_at)
             VALUES (:telegram_user_id, :state, :pending_chat_id, NOW(), NOW())
             ON DUPLICATE KEY UPDATE state = VALUES(state), pending_chat_id = VALUES(pending_chat_id), updated_at = NOW()'
        );
        $stmt->execute([
            'telegram_user_id' => (int) $telegramUserId,
            'state' => $state,
            'pending_chat_id' => $pendingChatId,
        ]);
    }

    public function get(int|string $telegramUserId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT telegram_user_id, state, pending_chat_id, updated_at
             FROM user_states
             WHERE telegram_user_id = :telegram_user_id
             LIMIT 1'
        );
        $stmt->execute(['telegram_user_id' => (int) $telegramUserId]);
        $state = $stmt->fetch();

        return $state ?: null;
    }

    public function delete(int|string $telegramUserId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM user_states WHERE telegram_user_id = :telegram_user_id');
        $stmt->execute(['telegram_user_id' => (int) $telegramUserId]);
    }
}
