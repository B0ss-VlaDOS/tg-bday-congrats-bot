<?php

declare(strict_types=1);

use App\MemberRepository;

require dirname(__DIR__) . '/bootstrap.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php8.4 bin/clear_birthday.php <chat_id> <telegram_user_id>\n");
    exit(1);
}

$chatId = (int) $argv[1];
$telegramUserId = (int) $argv[2];

$updated = (new MemberRepository($pdo))->clearBirthday($chatId, $telegramUserId);

if ($updated < 1) {
    fwrite(STDERR, "Member not found for selected chat.\n");
    exit(1);
}

$logger->info('cli.birthday_cleared', 'Member birthday cleared from CLI.', [
    'chat_id' => $chatId,
    'telegram_user_id' => $telegramUserId,
]);

echo "Birthday cleared.\n";
