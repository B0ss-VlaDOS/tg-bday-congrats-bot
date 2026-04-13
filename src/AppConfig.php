<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

final class AppConfig
{
    public function __construct(
        public readonly array $db,
        public readonly array $bot,
        public readonly array $app,
    ) {
    }

    public static function load(string $configPath): self
    {
        if (!is_file($configPath)) {
            throw new RuntimeException(sprintf(
                'Config file not found: %s. Copy config/settings.php.example to config/settings.php and fill it in.',
                $configPath
            ));
        }

        $config = require $configPath;

        if (!is_array($config)) {
            throw new RuntimeException('Config file must return an array.');
        }

        return new self(
            $config['db'] ?? [],
            $config['bot'] ?? [],
            $config['app'] ?? [],
        );
    }
}
