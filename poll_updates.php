<?php

declare(strict_types=1);

use App\ChatRepository;
use App\MemberRepository;
use App\SchemaManager;
use App\SettingsRepository;
use App\TelegramService;
use App\UpdateProcessor;
use App\UserStateRepository;

require dirname(__DIR__) . '/bootstrap.php';

(new SchemaManager($pdo))->migrate();

$settingsRepository = new SettingsRepository($pdo);
$settings = $settingsRepository->get();
$botToken = (string) (($settings['bot_token'] ?? '') ?: ($config->bot['token'] ?? ''));
$selectedChatId = isset($settings['selected_chat_id']) && $settings['selected_chat_id'] !== null
    ? (int) $settings['selected_chat_id']
    : null;

if ($botToken === '') {
    $logger->error('poll.token_missing', 'Bot token is not configured.');
    exit(1);
}

$offset = isset($settings['last_update_id']) && $settings['last_update_id'] !== null
    ? ((int) $settings['last_update_id'] + 1)
    : null;

$telegram = new TelegramService($botToken);
$processor = new UpdateProcessor(
    new ChatRepository($pdo),
    new MemberRepository($pdo),
    new UserStateRepository($pdo),
    $selectedChatId,
    $telegram,
    $logger
);

try {
    $updates = $telegram->getUpdates($offset, 100, 0, ['message', 'chat_member']);
    $lastUpdateId = null;

    foreach ($updates as $update) {
        if (!is_array($update)) {
            continue;
        }

        $processor->process($update);

        if (isset($update['update_id'])) {
            $lastUpdateId = (int) $update['update_id'];
        }
    }

    if ($lastUpdateId !== null) {
        $settingsRepository->update(['last_update_id' => $lastUpdateId]);
    }

    $logger->info('poll.completed', 'Polling cycle completed.', [
        'processed_updates' => count($updates),
        'last_update_id' => $lastUpdateId,
    ]);
} catch (Throwable $exception) {
    $logger->error('poll.failed', 'Polling cycle failed.', [
        'error' => $exception->getMessage(),
    ]);
    exit(1);
}
