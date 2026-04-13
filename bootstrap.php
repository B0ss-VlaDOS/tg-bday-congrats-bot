<?php

declare(strict_types=1);

use App\AppConfig;
use App\Database;
use App\Logger;

require __DIR__ . '/vendor/autoload.php';

$config = AppConfig::load(__DIR__ . '/config/settings.php');
date_default_timezone_set($config->app['timezone'] ?? 'UTC');

$pdo = Database::connect($config);
$logger = new Logger($pdo, $config->app['log_file'] ?? (__DIR__ . '/storage/logs/app.log'));
