<?php

declare(strict_types=1);

use App\SettingsRepository;
use App\TelegramService;

require dirname(__DIR__) . '/bootstrap.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php8.4 bin/send_test.php '<text>' [chat_id]\n");
    exit(1);
}

$text = $argv[1];
$chatId = $argv[2] ?? null;
$settings = (new SettingsRepository($pdo))->get();

if ($chatId === null || $chatId === '') {
    $chatId = $settings['selected_chat_id'] ?? null;
}

if ($chatId === null || $chatId === '') {
    fwrite(STDERR, "Chat ID is not set. Pass it explicitly or configure selected_chat_id.\n");
    exit(1);
}

$token = $settings['bot_token'] ?: ($config->bot['token'] ?? '');

if ($token === '') {
    fwrite(STDERR, "Bot token is empty.\n");
    exit(1);
}

$result = (new TelegramService($token))->sendMessage((int) $chatId, $text);
$logger->info('cli.test_message_sent', 'Test message sent from CLI.', [
    'chat_id' => (int) $chatId,
]);

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
