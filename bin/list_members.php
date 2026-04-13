<?php

declare(strict_types=1);

use App\MemberRepository;

require dirname(__DIR__) . '/bootstrap.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php8.4 bin/list_members.php <chat_id> [active|all] [missing-birthday]\n");
    exit(1);
}

$chatId = (int) $argv[1];
$scope = $argv[2] ?? 'all';
$filter = $argv[3] ?? '';

$activeOnly = $scope === 'active';
$missingBirthdayOnly = $filter === 'missing-birthday';
$members = (new MemberRepository($pdo))->getMembers($chatId, $activeOnly, $missingBirthdayOnly);

if ($members === []) {
    echo "No members found.\n";
    exit(0);
}

foreach ($members as $member) {
    printf(
        "%s | %s %s | @%s | status=%s | in_chat=%s | birthday=%s.%s | seen=%s\n",
        $member['telegram_user_id'],
        $member['first_name'],
        $member['last_name'] ?? '',
        $member['username'] ?? '',
        $member['status'],
        $member['is_in_chat'],
        $member['birth_day'] ?? '-',
        $member['birth_month'] ?? '-',
        $member['last_seen_at']
    );
}
