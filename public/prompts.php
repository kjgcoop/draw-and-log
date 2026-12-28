<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Images;
use Kjgcoop\DrawAndLog\Page;

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$error = '';
$caption = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST) {
        // PHP throws the whole form away when an upload exceeds post_max_size.
        $error = 'That image is larger than the server allows.';
    } else {
        $app->auth->requireFormToken();
        try {
            switch ($_POST['do'] ?? '') {
                case 'add-lines':
                    $added = $app->prompts->addLines((string) ($_POST['lines'] ?? ''));
                    header("Location: prompts.php?added=$added", true, 303);
                    exit;
                case 'add-image':
                    $caption = (string) ($_POST['caption'] ?? '');
                    $app->prompts->add($caption, $app->images->store(Images::uploadedFile($_FILES['image'] ?? [])));
                    header('Location: prompts.php?added=1', true, 303);
                    exit;
                case 'retire':
                case 'restore':
                    $app->prompts->setActive((int) ($_POST['id'] ?? 0), $_POST['do'] === 'restore');
                    header('Location: prompts.php', true, 303);
                    exit;
            }
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        }
    }
}

$prompts = $app->prompts->all();
$activeCount = count(array_filter($prompts, static fn ($p) => $p['active']));

Page::start('Prompts');
?>
<?php if ($error): ?>
<p class="error" role="alert"><?= Page::e($error) ?></p>
<?php elseif (isset($_GET['added'])): ?>
<p class="notice" role="status">Added <?= (int) $_GET['added'] ?>. Any already on the list were skipped.</p>
<?php endif ?>

<form method="post">
    <?php Page::formToken($app->auth) ?>
    <label>Add words, one prompt per line
        <textarea name="lines" rows="4" required></textarea>
    </label>
    <button class="primary" name="do" value="add-lines">Add words</button>
</form>

<form method="post" enctype="multipart/form-data">
    <?php Page::formToken($app->auth) ?>
    <label>Add a picture <small><?= Page::e(Page::uploadHint()) ?></small>
        <input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp" required>
    </label>
    <label>Words to go with it (optional)
        <input type="text" name="caption" value="<?= Page::e($caption) ?>">
    </label>
    <button class="primary" name="do" value="add-image">Add picture</button>
</form>

<h2><?= $activeCount ?> in rotation</h2>
<ul class="prompt-list">
    <?php foreach ($prompts as $prompt): ?>
    <li<?= $prompt['active'] ? '' : ' class="retired"' ?>>
        <?php if ($prompt['image'] !== null): ?>
        <?php Page::picture($prompt['image'], 'Prompt picture') ?>
        <?php endif ?>
        <span>
            <?= Page::e($prompt['text'] !== '' ? $prompt['text'] : 'Picture') ?>
            <?php if ($prompt['sleep_until']): ?>
            <small>sleeping until <?= Page::e(Page::niceDate($prompt['sleep_until'])) ?></small>
            <?php endif ?>
        </span>
        <form method="post">
            <?php Page::formToken($app->auth) ?>
            <input type="hidden" name="id" value="<?= (int) $prompt['id'] ?>">
            <button name="do" value="<?= $prompt['active'] ? 'retire' : 'restore' ?>"><?= $prompt['active'] ? 'Retire' : 'Restore' ?></button>
        </form>
    </li>
    <?php endforeach ?>
</ul>
<?php
Page::end();
