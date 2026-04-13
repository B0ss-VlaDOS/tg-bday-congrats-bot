<?php

declare(strict_types=1);

namespace App;

use PDO;

final class SendLogRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function wasSentForDate(int|string $chatId, string $date): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM send_log WHERE chat_id = :chat_id AND send_date = :send_date LIMIT 1');
        $stmt->execute([
            'chat_id' => (int) $chatId,
            'send_date' => $date,
        ]);

        return (bool) $stmt->fetchColumn();
    }

    public function log(int|string $chatId, string $date, string $messageText, string $status, ?string $errorText = null): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO send_log (chat_id, send_date, message_text, status, error_text, created_at)
             VALUES (:chat_id, :send_date, :message_text, :status, :error_text, NOW())
             ON DUPLICATE KEY UPDATE status = VALUES(status), error_text = VALUES(error_text), message_text = VALUES(message_text)'
        );

        $stmt->execute([
            'chat_id' => (int) $chatId,
            'send_date' => $date,
            'message_text' => $messageText,
            'status' => $status,
            'error_text' => $errorText,
        ]);
    }

    public function getRecent(int $limit = 30): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT chat_id, send_date, status, error_text, created_at, message_text
             FROM send_log
             ORDER BY id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
