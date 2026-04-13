<?php

declare(strict_types=1);

namespace App;

final class BirthdayMessageBuilder
{
    public function build(array $members, string $template): string
    {
        $lines = array_map([$this, 'formatMember'], $members);
        return str_replace('{users}', implode("\n", $lines), $template);
    }

    private function formatMember(array $member): string
    {
        $nameParts = array_filter([
            $member['first_name'] ?? '',
            $member['last_name'] ?? '',
        ]);

        $name = trim(implode(' ', $nameParts));
        $username = trim((string) ($member['username'] ?? ''));

        if ($username !== '') {
            return sprintf('%s (@%s)', $name, ltrim($username, '@'));
        }

        return $name;
    }
}
