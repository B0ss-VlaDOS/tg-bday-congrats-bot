<?php

declare(strict_types=1);

use App\ChatRepository;
use App\MemberRepository;
use App\TelegramService;
use App\UpdateProcessor;
use App\UserStateRepository;

require dirname(__DIR__) . '/bootstrap.php';

$expectedSecret = (string) ($config->bot['webhook_secret'] ?? '');
$actualSecret = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');

if ($expectedSecret !== '' && !hash_equals($expectedSecret, $actualSecret)) {
    $logger->error('telegram.webhook.secret_invalid', 'Webhook secret token mismatch.', [
        'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
    http_response_code(403);
    exit('Forbidden');
}

$rawBody = file_get_contents('php://input') ?: '';
$update = json_decode($rawBody, true);

if (!is_array($update)) {
    $logger->error('telegram.webhook.invalid_json', 'Invalid webhook payload.', [
        'raw' => $rawBody,
    ]);
    http_response_code(400);
    exit('Invalid JSON');
}

$settingsRepository = new App\SettingsRepository($pdo);
$settings = $settingsRepository->get();
$botToken = (string) (($settings['bot_token'] ?? '') ?: ($config->bot['token'] ?? ''));
$selectedChatId = isset($settings['selected_chat_id']) && $settings['selected_chat_id'] !== null
    ? (int) $settings['selected_chat_id']
    : null;

if ($botToken === '') {
    http_response_code(500);
    exit('Bot token is empty');
}

$processor = new UpdateProcessor(
    new ChatRepository($pdo),
    new MemberRepository($pdo),
    new UserStateRepository($pdo),
    $selectedChatId,
    new TelegramService($botToken),
    $logger
);

$processor->process($update);

http_response_code(200);
echo 'OK';
