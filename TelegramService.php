<?php

declare(strict_types=1);

namespace App;

use Telegram\Bot\Api;
use Telegram\Bot\FileUpload\InputFile;

final class TelegramService
{
    private Api $api;

    public function __construct(string $token)
    {
        $this->api = new Api($token);
    }

    public function sendMessage(int|string $chatId, string $text): array
    {
        return $this->api->sendMessage([
            'chat_id' => $chatId,
            'text' => $text,
        ])->toArray();
    }

    public function sendPhoto(int|string $chatId, string $photoPath, string $caption = '', ?string $fileName = null): array
    {
        $payload = [
            'chat_id' => $chatId,
            'photo' => InputFile::create($photoPath, $fileName ?? basename($photoPath)),
        ];

        if ($caption !== '') {
            $payload['caption'] = $caption;
        }

        return $this->api->sendPhoto($payload)->toArray();
    }

    public function setWebhook(string $url, ?string $secretToken = null): array|bool
    {
        $payload = ['url' => $url];

        if ($secretToken) {
            $payload['secret_token'] = $secretToken;
        }

        return $this->api->setWebhook($payload);
    }

    public function getMe(): array
    {
        return $this->api->getMe()->toArray();
    }

    public function getWebhookInfo(): array
    {
        return $this->api->getWebhookInfo()->toArray();
    }

    public function getUpdates(?int $offset = null, int $limit = 100, int $timeout = 0, array $allowedUpdates = []): array
    {
        $payload = [
            'limit' => $limit,
            'timeout' => $timeout,
        ];

        if ($offset !== null) {
            $payload['offset'] = $offset;
        }

        if ($allowedUpdates !== []) {
            $payload['allowed_updates'] = $allowedUpdates;
        }

        $updates = $this->api->getUpdates($payload);
        $normalized = [];

        foreach ($updates as $update) {
            if (is_array($update)) {
                $normalized[] = $update;
                continue;
            }

            if (is_object($update) && method_exists($update, 'toArray')) {
                $normalized[] = $update->toArray();
            }
        }

        return $normalized;
    }

    public function sendBirthdayRequestPrompt(int|string $chatId, string $botUsername, int|string $groupChatId): array
    {
        $link = sprintf('https://t.me/%s?start=bd_%s', ltrim($botUsername, '@'), $groupChatId);
        $text = "Чтобы получать поздравления автоматически, напишите боту в личку и отправьте дату рождения в формате ДД.ММ:\n" . $link;

        return $this->sendMessage($chatId, $text);
    }
}
