<?php

declare(strict_types=1);

use App\SettingsRepository;

require dirname(__DIR__) . '/bootstrap.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php8.4 bin/set_template.php '<text with {users}>'\n");
    exit(1);
}

$template = $argv[1];
(new SettingsRepository($pdo))->update(['congrats_text' => $template]);
$logger->info('cli.template_updated', 'Congrats template updated from CLI.');
echo "Congrats template updated.\n";
