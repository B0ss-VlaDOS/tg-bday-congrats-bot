<?php

declare(strict_types=1);

use App\BirthdayMessageBuilder;
use App\MemberRepository;
use App\SendLogRepository;
use App\SettingsRepository;
use App\TelegramService;

require dirname(__DIR__) . '/bootstrap.php';

$settingsRepository = new SettingsRepository($pdo);
$memberRepository = new MemberRepository($pdo);
$sendLogRepository = new SendLogRepository($pdo);
$messageBuilder = new BirthdayMessageBuilder();

$settings = $settingsRepository->get();
$chatId = $settings['selected_chat_id'] ?? null;
$botToken = $settings['bot_token'] ?: ($config->bot['token'] ?? '');
$today = date('Y-m-d');

if ($chatId === null || $chatId === '') {
    $logger->error('cron.chat_missing', 'Selected chat is not configured.');
    exit(1);
}

if ($botToken === '') {
    $logger->error('cron.token_missing', 'Bot token is not configured.');
    exit(1);
}

if ($sendLogRepository->wasSentForDate((int) $chatId, $today)) {
    $logger->info('cron.duplicate_blocked', 'Birthday message already sent for today.', [
        'chat_id' => (int) $chatId,
        'send_date' => $today,
    ]);
    exit(0);
}

$members = $memberRepository->getBirthdayMembers((int) $chatId, (int) date('j'), (int) date('n'));

if ($members === []) {
    $logger->info('cron.no_birthdays', 'No birthdays for today.', [
        'chat_id' => (int) $chatId,
        'send_date' => $today,
    ]);
    exit(0);
}

$messageTemplate = (string) ($settings['congrats_text'] ?: "Сегодня день рождения у:\n{users}\n\nПоздравляем! 🎉");
$messageText = $messageBuilder->build($members, $messageTemplate);
$imagePath = (string) ($settings['congrats_image_path'] ?? '');
$telegram = new TelegramService($botToken);

try {
    if ($imagePath !== '' && is_file(dirname(__DIR__) . '/' . ltrim($imagePath, '/'))) {
        $telegram->sendPhoto(
            (int) $chatId,
            dirname(__DIR__) . '/' . ltrim($imagePath, '/'),
            $messageText
        );
    } else {
        $telegram->sendMessage((int) $chatId, $messageText);
    }
    $sendLogRepository->log((int) $chatId, $today, $messageText, 'sent');
    $settingsRepository->update(['last_birthday_send_date' => $today]);
    $logger->info('cron.message_sent', 'Birthday message sent.', [
        'chat_id' => (int) $chatId,
        'send_date' => $today,
        'member_count' => count($members),
        'used_image' => $imagePath !== '',
    ]);
} catch (Throwable $exception) {
    $sendLogRepository->log((int) $chatId, $today, $messageText, 'error', $exception->getMessage());
    $logger->error('cron.send_failed', 'Birthday message sending failed.', [
        'chat_id' => (int) $chatId,
        'send_date' => $today,
        'error' => $exception->getMessage(),
    ]);
    exit(1);
}
