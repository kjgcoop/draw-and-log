<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Auth;
use Kjgcoop\DrawAndLog\Page;

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';

$next = Auth::safeNext($_REQUEST['next'] ?? null);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    if (is_string($password) && $app->auth->logIn($password)) {
        header("Location: $next", true, 303);
        exit;
    }
    $error = $app->auth->isLockedOut()
        ? 'Too many wrong passwords. Try again in 15 minutes.'
        : 'Wrong password.';
}

Page::start('Log in', nav: false);
?>
<?php if ($error): ?>
<p class="error" role="alert"><?= Page::e($error) ?></p>
<?php endif ?>
<form method="post" action="login.php">
    <input type="hidden" name="next" value="<?= Page::e($next) ?>">
    <label>Password
        <input type="password" name="password" autocomplete="current-password" required autofocus>
    </label>
    <button class="primary">Log in</button>
</form>
<?php
Page::end();
