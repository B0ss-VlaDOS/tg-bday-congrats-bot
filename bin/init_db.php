<?php

declare(strict_types=1);

use App\SchemaManager;

require dirname(__DIR__) . '/bootstrap.php';

$sql = file_get_contents(dirname(__DIR__) . '/sql/schema.sql');

if ($sql === false) {
    fwrite(STDERR, "Schema file not found.\n");
    exit(1);
}

$pdo->exec($sql);
(new SchemaManager($pdo))->migrate();
echo "Database schema initialized.\n";
