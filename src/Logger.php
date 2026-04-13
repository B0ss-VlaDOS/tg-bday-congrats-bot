<?php

declare(strict_types=1);

namespace App;

use PDO;
use Throwable;

final class Logger
{
    public function __construct(
        private readonly ?PDO $pdo,
        private readonly string $logFile,
    ) {
    }

    public function info(string $eventType, string $message, array $context = []): void
    {
        $this->write('info', $eventType, $message, $context);
    }

    public function error(string $eventType, string $message, array $context = []): void
    {
        $this->write('error', $eventType, $message, $context);
    }

    private function write(string $level, string $eventType, string $message, array $context): void
    {
        $timestamp = date('Y-m-d H:i:s');
        $line = sprintf(
            "[%s] %s %s %s %s\n",
            $timestamp,
            strtoupper($level),
            $eventType,
            $message,
            $context === [] ? '' : json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        @file_put_contents($this->logFile, $line, FILE_APPEND);

        if ($this->pdo === null) {
            return;
        }

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO app_log (level, event_type, message, context_json, created_at) VALUES (:level, :event_type, :message, :context_json, NOW())'
            );
            $stmt->execute([
                'level' => $level,
                'event_type' => $eventType,
                'message' => $message,
                'context_json' => $context === [] ? null : json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        } catch (Throwable) {
        }
    }
}
