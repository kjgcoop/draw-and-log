<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Page;

// Both "I drew this" (?day=ID) and "Something else" (no ID) open this page.
// Nothing is recorded until the form is saved.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$day = null;
if (isset($_REQUEST['day'])) {
    $day = $app->days->find((int) $_REQUEST['day']);
    if (!$day) {
        http_response_code(404);
        exit('No such prompt.');
    }
}

$error = '';
$date = $day['date'] ?? $app->today();
$note = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $app->auth->requireFormToken();
    $date = (string) ($_POST['drawn_on'] ?? '');
    $note = (string) ($_POST['note'] ?? '');

    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsed || $parsed->format('Y-m-d') !== $date) {
        $error = 'Please choose a date.';
        $date = $app->today();
    } elseif ($date > $app->today()) {
        $error = "That date hasn't happened yet.";
    } else {
        $app->drawings->add($date, $day['id'] ?? null, $note);
        header('Location: index.php?saved=1', true, 303);
        exit;
    }
}

Page::start($day ? 'I drew this' : 'I drew something else');
if ($day) {
    Page::prompt($day['prompt_text'], $day['prompt_image']);
}
?>
<?php if ($error): ?>
<p class="error" role="alert"><?= Page::e($error) ?></p>
<?php endif ?>
<form method="post" action="log.php">
    <?php Page::formToken($app->auth) ?>
    <?php if ($day): ?>
    <input type="hidden" name="day" value="<?= (int) $day['id'] ?>">
    <?php endif ?>
    <label>When
        <input type="date" name="drawn_on" value="<?= Page::e($date) ?>" max="<?= Page::e($app->today()) ?>" required>
    </label>
    <label>Notes (optional)
        <textarea name="note" rows="5"><?= Page::e($note) ?></textarea>
    </label>
    <button class="primary">Save</button>
</form>
<?php
Page::end();
