<?php

declare(strict_types=1);

use App\TelegramService;

require dirname(__DIR__) . '/bootstrap.php';

$token = $config->bot['token'] ?? '';

if ($token === '') {
    fwrite(STDERR, "Bot token is empty in config/settings.php.\n");
    exit(1);
}

$result = (new TelegramService($token))->getWebhookInfo();
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
