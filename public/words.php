<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Page;

// For adding words to a batch of pictures after uploading them.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $app->auth->requireFormToken();
    foreach (is_array($_POST['text'] ?? null) ? $_POST['text'] : [] as $id => $text) {
        // Blank ones are left for next time.
        if (is_string($text) && trim($text) !== '') {
            $app->prompts->setText((int) $id, $text);
        }
    }
    header('Location: words.php?saved=1', true, 303);
    exit;
}

$prompts = $app->prompts->wordless(50);
$total = $app->prompts->countWordless();

Page::start('No words yet');
?>
<?php if (isset($_GET['saved'])): ?>
<p class="notice" role="status">Saved.</p>
<?php endif ?>
<p><a href="prompts.php">Back to the list</a></p>
<?php if (!$prompts): ?>
<p class="quiet">Every picture in rotation has words.</p>
<?php else: ?>
<p class="quiet">Words are optional. Leave any blank that you like as they are.<?= $total > count($prompts) ? ' These are the first ' . count($prompts) . " of $total." : '' ?></p>
<form method="post">
    <?php Page::formToken($app->auth) ?>
    <?php foreach ($prompts as $prompt): ?>
    <div class="edit-image">
        <?php Page::picture($prompt['image'], 'Prompt picture') ?>
        <label>Words
            <input type="text" name="text[<?= (int) $prompt['id'] ?>]">
        </label>
    </div>
    <?php endforeach ?>
    <button class="primary sticky">Save</button>
</form>
<?php endif ?>
<?php
Page::end();
