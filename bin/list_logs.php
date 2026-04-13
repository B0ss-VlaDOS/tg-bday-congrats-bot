<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$limit = isset($argv[1]) ? max(1, (int) $argv[1]) : 30;
$stmt = $pdo->prepare('SELECT level, event_type, message, created_at FROM app_log ORDER BY id DESC LIMIT :limit');
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

if ($rows === []) {
    echo "No logs found.\n";
    exit(0);
}

foreach ($rows as $row) {
    printf(
        "[%s] %s %s %s\n",
        $row['created_at'],
        strtoupper($row['level']),
        $row['event_type'],
        $row['message']
    );
}
