# Birthday Bot MVP

Minimal Telegram birthday bot for one group chat on PHP 8.4, MySQL, webhook and daily cron.

## What is included

- `telegram/webhook.php` receives Telegram updates.
- `cron/send_birthdays.php` sends one birthday message per day.
- `sql/schema.sql` creates required tables.
- `bin/*.php` replaces the first-version admin panel with CLI commands.

## Required before launch

1. Copy `config/settings.php.example` to `config/settings.php`.
2. Fill MySQL credentials, bot token and webhook secret.
3. Install dependencies with Composer 2 under PHP 8.4.
4. Initialize the database schema.
5. Set webhook.
6. Add bot to the target group and grant admin rights.
7. Select the target chat after the first updates arrive.

## Suggested deployment commands

```bash
cp config/settings.php.example config/settings.php
/usr/local/bin/php8.4 composer2.phar install --no-dev --optimize-autoloader
/usr/local/bin/php8.4 bin/init_db.php
/usr/local/bin/php8.4 bin/get_me.php
/usr/local/bin/php8.4 bin/set_webhook.php https://YOUR-DOMAIN/telegram/webhook.php
```

## CLI commands

```bash
/usr/local/bin/php8.4 bin/list_chats.php
/usr/local/bin/php8.4 bin/set_chat.php -1001234567890
/usr/local/bin/php8.4 bin/list_members.php -1001234567890 active
/usr/local/bin/php8.4 bin/list_members.php -1001234567890 all missing-birthday
/usr/local/bin/php8.4 bin/set_birthday.php -1001234567890 123456789 11 4
/usr/local/bin/php8.4 bin/clear_birthday.php -1001234567890 123456789
/usr/local/bin/php8.4 bin/send_test.php 'Тест'
/usr/local/bin/php8.4 bin/get_webhook_info.php
/usr/local/bin/php8.4 bin/list_logs.php 50
/usr/local/bin/php8.4 bin/set_template.php 'Сегодня день рождения у:\n{users}\n\nПоздравляем! 🎉'
/usr/local/bin/php8.4 cron/send_birthdays.php
```

## Cron

```cron
0 9 * * * /usr/local/bin/php8.4 /home/m/moskvichev/moskvichev.beget.tech/public_html/cron/send_birthdays.php >> /home/m/moskvichev/moskvichev.beget.tech/public_html/storage/logs/cron.log 2>&1
```
