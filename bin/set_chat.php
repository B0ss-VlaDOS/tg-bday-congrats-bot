<?php

declare(strict_types=1);

use App\SettingsRepository;

require dirname(__DIR__) . '/bootstrap.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php8.4 bin/set_chat.php <chat_id>\n");
    exit(1);
}

$chatId = (int) $argv[1];
(new SettingsRepository($pdo))->update(['selected_chat_id' => $chatId]);
$logger->info('cli.chat_updated', 'Selected chat updated from CLI.', ['chat_id' => $chatId]);
echo "Selected chat updated: {$chatId}\n";
