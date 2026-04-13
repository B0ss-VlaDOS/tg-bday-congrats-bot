<?php

declare(strict_types=1);

use App\SettingsRepository;

require dirname(__DIR__) . '/bootstrap.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php8.4 bin/set_token.php <bot_token>\n");
    exit(1);
}

$token = trim($argv[1]);
(new SettingsRepository($pdo))->update(['bot_token' => $token]);
$logger->info('cli.token_updated', 'Bot token updated from CLI.');
echo "Bot token updated.\n";
