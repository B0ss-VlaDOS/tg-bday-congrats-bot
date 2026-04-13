<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$stmt = $pdo->query('SELECT chat_id, title, type, is_active, updated_at FROM chats ORDER BY updated_at DESC, chat_id DESC');
$rows = $stmt->fetchAll();

if ($rows === []) {
    echo "No chats found.\n";
    exit(0);
}

foreach ($rows as $row) {
    printf(
        "%s | %s | type=%s | active=%s | updated=%s\n",
        $row['chat_id'],
        $row['title'],
        $row['type'],
        $row['is_active'],
        $row['updated_at']
    );
}
