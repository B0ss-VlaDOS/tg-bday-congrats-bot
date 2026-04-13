<?php

declare(strict_types=1);

use App\AppLogRepository;
use App\BirthdayMessageBuilder;
use App\ChatRepository;
use App\MemberRepository;
use App\SchemaManager;
use App\SendLogRepository;
use App\SettingsRepository;
use App\TelegramService;
use App\UploadedImageManager;

require dirname(__DIR__) . '/bootstrap.php';

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_name('birthday_bot_admin');
session_start();

(new SchemaManager($pdo))->migrate();

$settingsRepository = new SettingsRepository($pdo);
$chatRepository = new ChatRepository($pdo);
$memberRepository = new MemberRepository($pdo);
$sendLogRepository = new SendLogRepository($pdo);
$appLogRepository = new AppLogRepository($pdo);
$imageManager = new UploadedImageManager(dirname(__DIR__));
$birthdayMessageBuilder = new BirthdayMessageBuilder();

$settings = $settingsRepository->get();
$selectedChatId = isset($settings['selected_chat_id']) && $settings['selected_chat_id'] !== null
    ? (int) $settings['selected_chat_id']
    : null;
$effectiveBotToken = (string) (($settings['bot_token'] ?? '') ?: ($config->bot['token'] ?? ''));
$authHash = (string) ($settings['admin_password_hash'] ?? '');
$isPasswordInitialized = $authHash !== '';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function admin_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function admin_redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function admin_flash(?string $type = null, ?string $message = null): ?array
{
    if ($type !== null && $message !== null) {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
        return null;
    }

    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function admin_is_authenticated(): bool
{
    return (bool) ($_SESSION['admin_authenticated'] ?? false);
}

function admin_require_auth(bool $isPasswordInitialized): void
{
    if (!$isPasswordInitialized || !admin_is_authenticated()) {
        admin_redirect('/admin/?tab=login');
    }
}

function admin_mask_token(string $token): string
{
    $length = strlen($token);

    if ($length <= 8) {
        return str_repeat('*', $length);
    }

    return substr($token, 0, 6) . str_repeat('*', max(0, $length - 10)) . substr($token, -4);
}

function admin_relative_url(string $path): string
{
    return '/' . ltrim($path, '/');
}

function admin_get_tab(): string
{
    $allowedTabs = ['settings', 'chat', 'members', 'logs', 'password', 'test', 'login'];
    $tab = (string) ($_GET['tab'] ?? 'settings');

    return in_array($tab, $allowedTabs, true) ? $tab : 'settings';
}

$tab = admin_get_tab();
$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals((string) $_SESSION['csrf_token'], $csrfToken)) {
        http_response_code(400);
        exit('Invalid CSRF token.');
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'setup_password' && !$isPasswordInitialized) {
            $login = trim((string) ($_POST['login'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

            if ($login !== 'admin') {
                throw new RuntimeException('Use fixed login admin.');
            }

            if ($password === '' || strlen($password) < 8) {
                throw new RuntimeException('Password must be at least 8 characters long.');
            }

            if ($password !== $passwordConfirm) {
                throw new RuntimeException('Passwords do not match.');
            }

            $settingsRepository->update([
                'admin_password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $_SESSION['admin_authenticated'] = true;
            $logger->info('admin.password_initialized', 'Admin password initialized from admin panel.');
            admin_flash('success', 'Admin password has been initialized.');
            admin_redirect('/admin/');
        }

        if ($action === 'login') {
            $login = trim((string) ($_POST['login'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');

            if ($login !== 'admin' || !$isPasswordInitialized || !password_verify($password, $authHash)) {
                throw new RuntimeException('Invalid login or password.');
            }

            $_SESSION['admin_authenticated'] = true;
            admin_flash('success', 'Logged in.');
            admin_redirect('/admin/');
        }

        admin_require_auth($isPasswordInitialized);

        switch ($action) {
            case 'refresh_updates':
                $token = $effectiveBotToken;

                if ($token === '') {
                    throw new RuntimeException('Bot token is empty.');
                }

                $pollScript = dirname(__DIR__) . '/cron/poll_updates.php';
                $command = sprintf('php8.4 %s 2>&1', escapeshellarg($pollScript));
                exec($command, $output, $exitCode);

                if ($exitCode !== 0) {
                    throw new RuntimeException('Refresh failed: ' . trim(implode("\n", $output)));
                }

                $logger->info('admin.refresh_updates', 'Manual refresh triggered from admin panel.');
                admin_flash('success', 'Chat and members have been refreshed from Telegram updates.');
                admin_redirect('/admin/?tab=' . (($_POST['return_tab'] ?? 'chat') === 'members' ? 'members' : 'chat'));

            case 'save_token':
                $token = trim((string) ($_POST['bot_token'] ?? ''));

                if ($token === '') {
                    throw new RuntimeException('Bot token cannot be empty.');
                }

                $settingsRepository->update(['bot_token' => $token]);
                $logger->info('admin.bot_token_updated', 'Bot token updated from admin panel.');
                admin_flash('success', 'Bot token updated.');
                admin_redirect('/admin/?tab=settings');

            case 'save_congrats':
                $template = trim((string) ($_POST['congrats_text'] ?? ''));

                if ($template === '') {
                    throw new RuntimeException('Congrats text cannot be empty.');
                }

                $updateData = ['congrats_text' => $template];
                $removeImage = isset($_POST['remove_congrats_image']);

                if ($removeImage) {
                    $imageManager->deleteRelative((string) ($settings['congrats_image_path'] ?? ''));
                    $updateData['congrats_image_path'] = null;
                }

                if (isset($_FILES['congrats_image']) && ($_FILES['congrats_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $newPath = $imageManager->saveUploaded($_FILES['congrats_image'], 'birthday');
                    $imageManager->deleteRelative((string) ($settings['congrats_image_path'] ?? ''));
                    $updateData['congrats_image_path'] = $newPath;
                }

                $settingsRepository->update($updateData);
                $logger->info('admin.congrats_updated', 'Congrats template updated from admin panel.');
                admin_flash('success', 'Congrats settings updated.');
                admin_redirect('/admin/?tab=settings');

            case 'select_chat':
                $chatId = trim((string) ($_POST['selected_chat_id'] ?? ''));

                if ($chatId === '') {
                    throw new RuntimeException('Select a chat first.');
                }

                $settingsRepository->update(['selected_chat_id' => (int) $chatId]);
                $logger->info('admin.selected_chat_updated', 'Selected chat updated from admin panel.', [
                    'chat_id' => (int) $chatId,
                ]);
                admin_flash('success', 'Active chat updated.');
                admin_redirect('/admin/?tab=chat');

            case 'change_password':
                $currentPassword = (string) ($_POST['current_password'] ?? '');
                $newPassword = (string) ($_POST['new_password'] ?? '');
                $newPasswordConfirm = (string) ($_POST['new_password_confirm'] ?? '');

                if ($isPasswordInitialized && !password_verify($currentPassword, $authHash)) {
                    throw new RuntimeException('Current password is incorrect.');
                }

                if ($newPassword === '' || strlen($newPassword) < 8) {
                    throw new RuntimeException('New password must be at least 8 characters long.');
                }

                if ($newPassword !== $newPasswordConfirm) {
                    throw new RuntimeException('New passwords do not match.');
                }

                $settingsRepository->update([
                    'admin_password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                ]);
                $logger->info('admin.password_changed', 'Admin password changed from admin panel.');
                admin_flash('success', 'Admin password updated.');
                admin_redirect('/admin/?tab=password');

            case 'send_test':
                $chatId = $selectedChatId;
                $text = trim((string) ($_POST['test_text'] ?? ''));
                $token = $effectiveBotToken;

                if ($chatId === null) {
                    throw new RuntimeException('Select active chat first.');
                }

                if ($token === '') {
                    throw new RuntimeException('Bot token is empty.');
                }

                if ($text === '' && (($_FILES['test_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE)) {
                    throw new RuntimeException('Enter text or upload an image.');
                }

                $telegram = new TelegramService($token);

                if (isset($_FILES['test_image']) && ($_FILES['test_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $tmpName = (string) ($_FILES['test_image']['tmp_name'] ?? '');
                    $mime = $tmpName !== '' ? (string) mime_content_type($tmpName) : '';

                    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
                        throw new RuntimeException('Unsupported test image format. Use JPG, PNG, GIF or WEBP.');
                    }

                    $telegram->sendPhoto($chatId, $tmpName, $text, (string) ($_FILES['test_image']['name'] ?? 'image'));
                } else {
                    $telegram->sendMessage($chatId, $text);
                }

                $logger->info('admin.test_sent', 'Test message sent from admin panel.', [
                    'chat_id' => $chatId,
                ]);
                admin_flash('success', 'Test message sent.');
                admin_redirect('/admin/?tab=test');

            case 'send_birthday_now':
                $chatId = $selectedChatId;
                $token = $effectiveBotToken;

                if ($chatId === null) {
                    throw new RuntimeException('Select active chat first.');
                }

                if ($token === '') {
                    throw new RuntimeException('Bot token is empty.');
                }

                $todayMembers = $memberRepository->getBirthdayMembers($chatId, (int) date('j'), (int) date('n'));

                if ($todayMembers === []) {
                    throw new RuntimeException('No birthday members found for today.');
                }

                $messageTemplate = (string) (($settings['congrats_text'] ?? '') ?: "Сегодня день рождения у:\n{users}\n\nПоздравляем! 🎉");
                $messageText = $birthdayMessageBuilder->build($todayMembers, $messageTemplate);
                $telegram = new TelegramService($token);
                $imagePath = (string) ($settings['congrats_image_path'] ?? '');
                $absoluteImagePath = dirname(__DIR__) . '/' . ltrim($imagePath, '/');

                if ($imagePath !== '' && is_file($absoluteImagePath)) {
                    $telegram->sendPhoto($chatId, $absoluteImagePath, $messageText);
                } else {
                    $telegram->sendMessage($chatId, $messageText);
                }

                $sendLogRepository->log($chatId, date('Y-m-d'), $messageText, 'manual-sent');
                $logger->info('admin.manual_birthday_sent', 'Birthday message sent manually from admin panel.', [
                    'chat_id' => $chatId,
                    'member_count' => count($todayMembers),
                ]);
                admin_flash('success', 'Birthday message sent manually.');
                admin_redirect('/admin/?tab=test');

            case 'update_birthday':
                $chatId = (int) ($_POST['chat_id'] ?? 0);
                $telegramUserId = (int) ($_POST['telegram_user_id'] ?? 0);
                $day = trim((string) ($_POST['birth_day'] ?? ''));
                $month = trim((string) ($_POST['birth_month'] ?? ''));

                if ($chatId === 0 || $telegramUserId === 0) {
                    throw new RuntimeException('Invalid member.');
                }

                if ($day === '' || $month === '') {
                    $memberRepository->clearBirthday($chatId, $telegramUserId);
                } else {
                    $dayInt = (int) $day;
                    $monthInt = (int) $month;

                    if ($dayInt < 1 || $dayInt > 31 || $monthInt < 1 || $monthInt > 12) {
                        throw new RuntimeException('Invalid birthday.');
                    }

                    $memberRepository->setBirthday($chatId, $telegramUserId, $dayInt, $monthInt);
                }

                $logger->info('admin.member_birthday_updated', 'Member birthday updated from admin panel.', [
                    'chat_id' => $chatId,
                    'telegram_user_id' => $telegramUserId,
                ]);
                admin_flash('success', 'Birthday updated.');
                admin_redirect('/admin/?tab=members');
        }
    } catch (Throwable $exception) {
        admin_flash('error', $exception->getMessage());
        admin_redirect('/admin/?tab=' . $tab);
    }
}

if (!$isPasswordInitialized || !admin_is_authenticated()) {
    $flash = admin_flash();
    ?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Birthday Bot Admin</title>
    <link rel="stylesheet" href="/admin/style.css">
</head>
<body class="admin-login-body">
<main class="login-card">
    <h1>Birthday Bot Admin</h1>
    <?php if ($flash !== null): ?>
        <div class="flash flash-<?= admin_e($flash['type']) ?>"><?= admin_e($flash['message']) ?></div>
    <?php endif; ?>

    <?php if (!$isPasswordInitialized): ?>
        <p class="login-note">Первый вход: задайте пароль для фиксированного логина <code>admin</code>.</p>
        <form method="post" class="stack-form">
            <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="setup_password">
            <label>
                <span>Логин</span>
                <input type="text" name="login" value="admin" required>
            </label>
            <label>
                <span>Новый пароль</span>
                <input type="password" name="password" required>
            </label>
            <label>
                <span>Подтвердите пароль</span>
                <input type="password" name="password_confirm" required>
            </label>
            <button type="submit">Сохранить пароль</button>
        </form>
    <?php else: ?>
        <form method="post" class="stack-form">
            <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="login">
            <label>
                <span>Логин</span>
                <input type="text" name="login" value="admin" required>
            </label>
            <label>
                <span>Пароль</span>
                <input type="password" name="password" required>
            </label>
            <button type="submit">Войти</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
    <?php
    exit;
}

$flash = admin_flash();
$settings = $settingsRepository->get();
$selectedChatId = isset($settings['selected_chat_id']) && $settings['selected_chat_id'] !== null
    ? (int) $settings['selected_chat_id']
    : null;
$effectiveBotToken = (string) (($settings['bot_token'] ?? '') ?: ($config->bot['token'] ?? ''));
$chats = $chatRepository->getAll();
$membersFilter = (string) ($_GET['members_filter'] ?? 'active');
$membersFilter = in_array($membersFilter, ['active', 'all', 'missing'], true) ? $membersFilter : 'active';
$members = [];

if ($selectedChatId !== null) {
    $members = match ($membersFilter) {
        'all' => $memberRepository->getMembers($selectedChatId, false, false),
        'missing' => $memberRepository->getMembers($selectedChatId, false, true),
        default => $memberRepository->getMembers($selectedChatId, true, false),
    };
}

$appLogs = $appLogRepository->getRecent(30);
$sendLogs = $sendLogRepository->getRecent(20);
$currentImagePath = (string) ($settings['congrats_image_path'] ?? '');
$maskedToken = admin_mask_token($effectiveBotToken);
$todayBirthdayMembers = $selectedChatId !== null
    ? $memberRepository->getBirthdayMembers($selectedChatId, (int) date('j'), (int) date('n'))
    : [];
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Birthday Bot Admin</title>
    <link rel="stylesheet" href="/admin/style.css">
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <div>
            <h1>Birthday Bot</h1>
            <p class="sidebar-note">Админка управления ботом и поздравлениями.</p>
        </div>
        <nav class="nav">
            <a href="/admin/?tab=settings" class="<?= $tab === 'settings' ? 'active' : '' ?>">Настройки</a>
            <a href="/admin/?tab=chat" class="<?= $tab === 'chat' ? 'active' : '' ?>">Чат</a>
            <a href="/admin/?tab=members" class="<?= $tab === 'members' ? 'active' : '' ?>">Участники</a>
            <a href="/admin/?tab=test" class="<?= $tab === 'test' ? 'active' : '' ?>">Тестовая отправка</a>
            <a href="/admin/?tab=logs" class="<?= $tab === 'logs' ? 'active' : '' ?>">Логи</a>
            <a href="/admin/?tab=password" class="<?= $tab === 'password' ? 'active' : '' ?>">Пароль</a>
            <a href="/admin/logout.php">Выход</a>
        </nav>
    </aside>

    <main class="content">
        <?php if ($flash !== null): ?>
            <div class="flash flash-<?= admin_e($flash['type']) ?>"><?= admin_e($flash['message']) ?></div>
        <?php endif; ?>

        <?php if ($tab === 'settings'): ?>
            <section class="panel">
                <h2>Токен бота</h2>
                <p class="subtle">Текущий токен: <code><?= admin_e($maskedToken) ?></code></p>
                <form method="post" class="stack-form">
                    <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="save_token">
                    <label>
                        <span>Новый токен</span>
                        <input type="text" name="bot_token" value="<?= admin_e($effectiveBotToken) ?>" required>
                    </label>
                    <button type="submit">Сохранить токен</button>
                </form>
            </section>

            <section class="panel">
                <h2>Текст поздравления</h2>
                <form method="post" enctype="multipart/form-data" class="stack-form">
                    <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="save_congrats">
                    <label>
                        <span>Шаблон поздравления</span>
                        <textarea name="congrats_text" rows="7" required><?= admin_e((string) ($settings['congrats_text'] ?? '')) ?></textarea>
                    </label>
                    <p class="subtle">Используйте плейсхолдер <code>{users}</code>.</p>
                    <label>
                        <span>Изображение для поздравления</span>
                        <input type="file" name="congrats_image" accept="image/jpeg,image/png,image/gif,image/webp">
                    </label>
                    <?php if ($currentImagePath !== ''): ?>
                        <div class="image-preview">
                            <img src="<?= admin_e(admin_relative_url($currentImagePath)) ?>" alt="Congrats image preview">
                            <label class="checkbox">
                                <input type="checkbox" name="remove_congrats_image" value="1">
                                <span>Удалить текущее изображение</span>
                            </label>
                        </div>
                    <?php endif; ?>
                    <button type="submit">Сохранить поздравление</button>
                </form>
            </section>
        <?php endif; ?>

        <?php if ($tab === 'chat'): ?>
            <section class="panel">
                <h2>Выбор чата</h2>
                <form method="post" class="inline-toolbar">
                    <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="refresh_updates">
                    <input type="hidden" name="return_tab" value="chat">
                    <button type="submit">Обновить список чатов</button>
                </form>
                <form method="post" class="stack-form">
                    <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="select_chat">
                    <label>
                        <span>Активный чат</span>
                        <select name="selected_chat_id" required>
                            <option value="">Выберите чат</option>
                            <?php foreach ($chats as $chat): ?>
                                <option value="<?= admin_e((string) $chat['chat_id']) ?>" <?= $selectedChatId === (int) $chat['chat_id'] ? 'selected' : '' ?>>
                                    <?= admin_e($chat['title']) ?> (<?= admin_e((string) $chat['chat_id']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit">Сохранить чат</button>
                </form>

                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Название</th>
                            <th>chat_id</th>
                            <th>Тип</th>
                            <th>Обновлён</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($chats as $chat): ?>
                            <tr>
                                <td><?= admin_e($chat['title']) ?></td>
                                <td><code><?= admin_e((string) $chat['chat_id']) ?></code></td>
                                <td><?= admin_e($chat['type']) ?></td>
                                <td><?= admin_e($chat['updated_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($tab === 'members'): ?>
            <section class="panel">
                <h2>Участники группы</h2>
                <?php if ($selectedChatId === null): ?>
                    <p class="subtle">Сначала выберите активный чат.</p>
                <?php else: ?>
                    <form method="post" class="inline-toolbar">
                        <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="refresh_updates">
                        <input type="hidden" name="return_tab" value="members">
                        <button type="submit">Обновить участников</button>
                    </form>
                    <div class="toolbar">
                        <a href="/admin/?tab=members&members_filter=active" class="<?= $membersFilter === 'active' ? 'chip active' : 'chip' ?>">Только активные</a>
                        <a href="/admin/?tab=members&members_filter=all" class="<?= $membersFilter === 'all' ? 'chip active' : 'chip' ?>">Все</a>
                        <a href="/admin/?tab=members&members_filter=missing" class="<?= $membersFilter === 'missing' ? 'chip active' : 'chip' ?>">Без даты рождения</a>
                    </div>

                    <div class="table-wrap">
                        <table>
                            <thead>
                            <tr>
                                <th>telegram_user_id</th>
                                <th>Имя</th>
                                <th>Username</th>
                                <th>Статус</th>
                                <th>В группе</th>
                                <th>День</th>
                                <th>Месяц</th>
                                <th>Действие</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($members as $member): ?>
                                <tr>
                                    <td><code><?= admin_e((string) $member['telegram_user_id']) ?></code></td>
                                    <td><?= admin_e(trim(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? ''))) ?></td>
                                    <td><?= admin_e((string) ($member['username'] ?? '')) ?></td>
                                    <td><?= admin_e((string) $member['status']) ?></td>
                                    <td><?= (int) $member['is_in_chat'] === 1 ? 'Да' : 'Нет' ?></td>
                                    <td colspan="3">
                                        <form method="post" class="inline-form">
                                            <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="update_birthday">
                                            <input type="hidden" name="chat_id" value="<?= admin_e((string) $selectedChatId) ?>">
                                            <input type="hidden" name="telegram_user_id" value="<?= admin_e((string) $member['telegram_user_id']) ?>">
                                            <input type="number" name="birth_day" min="1" max="31" value="<?= admin_e((string) ($member['birth_day'] ?? '')) ?>" placeholder="День">
                                            <input type="number" name="birth_month" min="1" max="12" value="<?= admin_e((string) ($member['birth_month'] ?? '')) ?>" placeholder="Месяц">
                                            <button type="submit">Сохранить</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($tab === 'test'): ?>
            <section class="panel">
                <h2>Тестовая отправка</h2>
                <p class="subtle">Отправка идёт в выбранный активный чат.</p>
                <form method="post" enctype="multipart/form-data" class="stack-form">
                    <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="send_test">
                    <label>
                        <span>Текст</span>
                        <textarea name="test_text" rows="5" placeholder="Текст сообщения или подпись к изображению"></textarea>
                    </label>
                    <label>
                        <span>Изображение</span>
                        <input type="file" name="test_image" accept="image/jpeg,image/png,image/gif,image/webp">
                    </label>
                    <button type="submit">Отправить в чат</button>
                </form>
            </section>

            <section class="panel">
                <h2>Именинники сегодня</h2>
                <?php if ($selectedChatId === null): ?>
                    <p class="subtle">Сначала выберите активный чат.</p>
                <?php elseif ($todayBirthdayMembers === []): ?>
                    <p class="subtle">На сегодня именинников не найдено.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                            <tr>
                                <th>Имя</th>
                                <th>Username</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($todayBirthdayMembers as $member): ?>
                                <tr>
                                    <td><?= admin_e(trim(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? ''))) ?></td>
                                    <td><?= admin_e((string) ($member['username'] ?? '')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <form method="post" class="inline-toolbar">
                        <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="send_birthday_now">
                        <button type="submit">Отправить поздравление сейчас</button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($tab === 'logs'): ?>
            <section class="panel">
                <h2>Логи приложения</h2>
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Время</th>
                            <th>Уровень</th>
                            <th>Событие</th>
                            <th>Сообщение</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($appLogs as $log): ?>
                            <tr>
                                <td><?= admin_e($log['created_at']) ?></td>
                                <td><?= admin_e(strtoupper($log['level'])) ?></td>
                                <td><?= admin_e($log['event_type']) ?></td>
                                <td><?= admin_e($log['message']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="panel">
                <h2>Логи отправок</h2>
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Время</th>
                            <th>Дата</th>
                            <th>chat_id</th>
                            <th>Статус</th>
                            <th>Ошибка</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($sendLogs as $log): ?>
                            <tr>
                                <td><?= admin_e($log['created_at']) ?></td>
                                <td><?= admin_e($log['send_date']) ?></td>
                                <td><code><?= admin_e((string) $log['chat_id']) ?></code></td>
                                <td><?= admin_e($log['status']) ?></td>
                                <td><?= admin_e((string) ($log['error_text'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($tab === 'password'): ?>
            <section class="panel">
                <h2>Изменение админского пароля</h2>
                <form method="post" class="stack-form">
                    <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="change_password">
                    <label>
                        <span>Текущий пароль</span>
                        <input type="password" name="current_password" required>
                    </label>
                    <label>
                        <span>Новый пароль</span>
                        <input type="password" name="new_password" required>
                    </label>
                    <label>
                        <span>Подтвердите новый пароль</span>
                        <input type="password" name="new_password_confirm" required>
                    </label>
                    <button type="submit">Сменить пароль</button>
                </form>
            </section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
