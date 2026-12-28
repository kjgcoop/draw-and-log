<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Page;
use Kjgcoop\DrawAndLog\Uploads;

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST) {
        // PHP throws the whole form away when an upload exceeds post_max_size.
        $errors[] = ['name' => 'Nothing was added', 'message' => 'Those pictures are larger than the server allows.'];
    } else {
        $app->auth->requireFormToken();
        switch ($_POST['do'] ?? '') {
            case 'add-lines':
                $added = $app->prompts->addLines((string) ($_POST['lines'] ?? ''));
                header("Location: prompts.php?added=$added", true, 303);
                exit;
            case 'add-images':
                // Only used without app.js, which sends them to upload.php instead.
                set_time_limit(180);
                $result = Uploads::each('images', $app->prompts->addImage(...));
                $errors = $result['errors'];
                if (!$errors) {
                    header("Location: prompts.php?added={$result['added']}&skipped={$result['skipped']}", true, 303);
                    exit;
                }
                break;
            case 'retire':
            case 'restore':
                $app->prompts->setActive((int) ($_POST['id'] ?? 0), $_POST['do'] === 'restore');
                header('Location: prompts.php', true, 303);
                exit;
        }
    }
}

$prompts = $app->prompts->all();
$activeCount = count(array_filter($prompts, static fn ($p) => $p['active']));
$wordless = $app->prompts->countWordless();

Page::start('Prompts');
?>
<?php foreach ($errors as $error): ?>
<p class="error" role="alert"><?= Page::e("{$error['name']}: {$error['message']}") ?></p>
<?php endforeach ?>
<?php if (isset($_GET['added'])): ?>
<p class="notice" role="status">Added <?= (int) $_GET['added'] ?>.<?= empty($_GET['skipped']) ? ' Any already on the list were skipped.' : ' Skipped ' . (int) $_GET['skipped'] . ' already on the list.' ?></p>
<?php endif ?>
<?php if ($wordless): ?>
<p><a class="button" href="words.php">Add words to pictures (<?= $wordless ?> without)</a></p>
<?php endif ?>

<form method="post">
    <?php Page::formToken($app->auth) ?>
    <label>Add words, one prompt per line
        <textarea name="lines" rows="4" required></textarea>
    </label>
    <button class="primary" name="do" value="add-lines">Add words</button>
</form>

<form <?= Page::uploadForm() ?> data-next="prompts.php?from=upload">
    <?php Page::formToken($app->auth) ?>
    <label><span>Choose pictures</span> <small><?= Page::e(Page::uploadHint()) ?> You can add words afterwards.</small>
        <input type="file" name="images[]" data-kind="prompt" data-more="Choose more pictures" accept="image/jpeg,image/png,image/gif,image/webp" multiple required>
    </label>
    <button class="primary" name="do" value="add-images">Upload pictures</button>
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
            <small><a href="prompt.php?id=<?= (int) $prompt['id'] ?>">Edit</a></small>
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
