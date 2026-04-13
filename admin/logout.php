<?php

declare(strict_types=1);

session_name('birthday_bot_admin');
session_start();
$_SESSION = [];
session_destroy();

header('Location: /admin/');
exit;
