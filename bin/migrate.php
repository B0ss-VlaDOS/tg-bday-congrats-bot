<?php

declare(strict_types=1);

use App\SchemaManager;

require dirname(__DIR__) . '/bootstrap.php';

(new SchemaManager($pdo))->migrate();
echo "Schema migration completed.\n";
