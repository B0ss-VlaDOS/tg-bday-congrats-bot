<?php

declare(strict_types=1);

namespace App;

use PDO;

final class MemberRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function upsertFromTelegramUser(int|string $chatId, array $user, string $status, bool $isInChat): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO members (
                chat_id, telegram_user_id, first_name, last_name, username, status, is_in_chat, first_seen_at, last_seen_at, updated_at
             ) VALUES (
                :chat_id, :telegram_user_id, :first_name, :last_name, :username, :status, :is_in_chat, NOW(), NOW(), NOW()
             )
             ON DUPLICATE KEY UPDATE
                first_name = VALUES(first_name),
                last_name = VALUES(last_name),
                username = VALUES(username),
                status = VALUES(status),
                is_in_chat = VALUES(is_in_chat),
                last_seen_at = NOW(),
                updated_at = NOW()'
        );

        $stmt->execute([
            'chat_id' => (int) $chatId,
            'telegram_user_id' => (int) $user['id'],
            'first_name' => $user['first_name'] ?? '',
            'last_name' => $user['last_name'] ?? null,
            'username' => $user['username'] ?? null,
            'status' => $status,
            'is_in_chat' => $isInChat ? 1 : 0,
        ]);
    }

    public function upsertPrivateUserToChat(int|string $chatId, array $user): void
    {
        $this->upsertFromTelegramUser($chatId, $user, 'member', true);
    }

    public function setBirthday(int|string $chatId, int|string $telegramUserId, ?int $day, ?int $month): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE members
             SET birth_day = :birth_day, birth_month = :birth_month, updated_at = NOW()
             WHERE chat_id = :chat_id AND telegram_user_id = :telegram_user_id'
        );
        $stmt->execute([
            'birth_day' => $day,
            'birth_month' => $month,
            'chat_id' => (int) $chatId,
            'telegram_user_id' => (int) $telegramUserId,
        ]);

        return $stmt->rowCount();
    }

    public function clearBirthday(int|string $chatId, int|string $telegramUserId): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE members
             SET birth_day = NULL, birth_month = NULL, updated_at = NOW()
             WHERE chat_id = :chat_id AND telegram_user_id = :telegram_user_id'
        );
        $stmt->execute([
            'chat_id' => (int) $chatId,
            'telegram_user_id' => (int) $telegramUserId,
        ]);

        return $stmt->rowCount();
    }

    public function deleteByChatAndUser(int|string $chatId, int|string $telegramUserId): int
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM members
             WHERE chat_id = :chat_id AND telegram_user_id = :telegram_user_id'
        );
        $stmt->execute([
            'chat_id' => (int) $chatId,
            'telegram_user_id' => (int) $telegramUserId,
        ]);

        return $stmt->rowCount();
    }

    public function getBirthdayMembers(int|string $chatId, int $day, int $month): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT telegram_user_id, first_name, last_name, username
             FROM members
             WHERE chat_id = :chat_id
               AND is_in_chat = 1
               AND birth_day = :birth_day
               AND birth_month = :birth_month
             ORDER BY first_name, last_name, telegram_user_id'
        );
        $stmt->execute([
            'chat_id' => (int) $chatId,
            'birth_day' => $day,
            'birth_month' => $month,
        ]);

        return $stmt->fetchAll();
    }

    public function getMembers(int|string $chatId, bool $activeOnly = false, bool $missingBirthdayOnly = false): array
    {
        $conditions = ['chat_id = :chat_id'];
        $params = ['chat_id' => (int) $chatId];

        if ($activeOnly) {
            $conditions[] = 'is_in_chat = 1';
        }

        if ($missingBirthdayOnly) {
            $conditions[] = '(birth_day IS NULL OR birth_month IS NULL)';
        }

        $sql = sprintf(
            'SELECT telegram_user_id, first_name, last_name, username, status, is_in_chat, birth_day, birth_month, last_seen_at
             FROM members
             WHERE %s
             ORDER BY is_in_chat DESC, first_name, last_name, telegram_user_id',
            implode(' AND ', $conditions)
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function setBirthdayForUserAcrossChats(int|string $telegramUserId, int $day, int $month): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE members
             SET birth_day = :birth_day, birth_month = :birth_month, updated_at = NOW()
             WHERE telegram_user_id = :telegram_user_id'
        );
        $stmt->execute([
            'birth_day' => $day,
            'birth_month' => $month,
            'telegram_user_id' => (int) $telegramUserId,
        ]);

        return $stmt->rowCount();
    }

    public function setBirthdayForChatUser(int|string $chatId, int|string $telegramUserId, int $day, int $month): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE members
             SET birth_day = :birth_day, birth_month = :birth_month, updated_at = NOW()
             WHERE chat_id = :chat_id AND telegram_user_id = :telegram_user_id'
        );
        $stmt->execute([
            'birth_day' => $day,
            'birth_month' => $month,
            'chat_id' => (int) $chatId,
            'telegram_user_id' => (int) $telegramUserId,
        ]);

        return $stmt->rowCount();
    }

    public function getActiveChatsForUser(int|string $telegramUserId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT chat_id, first_name, last_name, username
             FROM members
             WHERE telegram_user_id = :telegram_user_id
               AND is_in_chat = 1
             ORDER BY updated_at DESC'
        );
        $stmt->execute(['telegram_user_id' => (int) $telegramUserId]);

        return $stmt->fetchAll();
    }
}
