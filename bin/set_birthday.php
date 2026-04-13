<?php

declare(strict_types=1);

use App\MemberRepository;

require dirname(__DIR__) . '/bootstrap.php';

if ($argc < 5) {
    fwrite(STDERR, "Usage: php8.4 bin/set_birthday.php <chat_id> <telegram_user_id> <day> <month>\n");
    exit(1);
}

$chatId = (int) $argv[1];
$telegramUserId = (int) $argv[2];
$day = (int) $argv[3];
$month = (int) $argv[4];

if ($day < 1 || $day > 31 || $month < 1 || $month > 12) {
    fwrite(STDERR, "Invalid day or month.\n");
    exit(1);
}

$updated = (new MemberRepository($pdo))->setBirthday($chatId, $telegramUserId, $day, $month);

if ($updated < 1) {
    fwrite(STDERR, "Member not found for selected chat.\n");
    exit(1);
}

$logger->info('cli.birthday_updated', 'Member birthday updated from CLI.', [
    'chat_id' => $chatId,
    'telegram_user_id' => $telegramUserId,
    'birth_day' => $day,
    'birth_month' => $month,
]);

echo "Birthday updated.\n";
