<?php

declare(strict_types=1);

namespace App;

use PDO;

final class AppLogRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getRecent(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT level, event_type, message, context_json, created_at
             FROM app_log
             ORDER BY id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
