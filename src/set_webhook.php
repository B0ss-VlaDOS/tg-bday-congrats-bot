<?php

declare(strict_types=1);

use App\TelegramService;

require dirname(__DIR__) . '/bootstrap.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php8.4 bin/set_webhook.php <https://domain/path>\n");
    exit(1);
}

$token = $config->bot['token'] ?? '';

if ($token === '') {
    fwrite(STDERR, "Bot token is empty in config/settings.php.\n");
    exit(1);
}

$url = trim($argv[1]);
$secret = $config->bot['webhook_secret'] ?? null;
$result = (new TelegramService($token))->setWebhook($url, $secret ?: null);
$logger->info('cli.webhook_set', 'Webhook configured from CLI.', ['url' => $url]);

if (is_bool($result)) {
    echo json_encode(['ok' => $result], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
