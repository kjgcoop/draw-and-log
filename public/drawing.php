<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Images;
use Kjgcoop\DrawAndLog\Page;

// Everything about one drawing.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$drawing = isset($_GET['id']) ? $app->drawings->find((int) $_GET['id']) : null;
if (!$drawing) {
    Page::notFound('That entry does not exist.');
}
$id = $drawing['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $app->auth->requireFormToken();
    $app->drawings->setHidden($id, ($_POST['do'] ?? '') === 'hide');
    header("Location: drawing.php?id=$id", true, 303);
    exit;
}

$images = $app->drawings->images($id);
$shown = array_filter($images, static fn ($image) => $image['hidden_at'] === null);
$hiddenCount = count($images) - count($shown);
$references = $app->references->of($id);
$day = $drawing['drawn_on'];

Page::start($drawing['day_id'] ? 'I drew the prompt' : 'I drew something else');
?>
<p><a href="day.php?date=<?= Page::e($day) ?>"><?= Page::e(Page::niceDate($day)) ?></a></p>
<?php if ($drawing['hidden_at']): ?>
<p class="notice" role="status">This entry is hidden. It doesn't show on the calendar or in lists.</p>
<?php elseif (isset($_GET['saved'])): ?>
<p class="notice" role="status">Saved. Nice work!</p>
<?php endif ?>

<?php Page::note($drawing['note']) ?>

<?php foreach ($shown as $image): ?>
<figure>
    <?php Page::picture($image['file'], Page::alt($image), Images::SCREEN, $image['original']) ?>
    <?php if ($image['note'] !== ''): ?>
    <figcaption><?= nl2br(Page::e($image['note'])) ?></figcaption>
    <?php endif ?>
</figure>
<?php endforeach ?>
<?php if (!$shown): ?>
<p class="quiet">No photos.</p>
<?php endif ?>
<?php if ($hiddenCount): ?>
<p class="quiet"><?= $hiddenCount ?> hidden <?= $hiddenCount === 1 ? 'picture' : 'pictures' ?>. Use Edit to show <?= $hiddenCount === 1 ? 'it' : 'them' ?> again.</p>
<?php endif ?>

<?php if ($drawing['day_id']): ?>
<h2>The prompt</h2>
    <?php Page::prompt($drawing['prompt_text'], $drawing['prompt_image']) ?>
<?php endif ?>

<?php if ($references): ?>
<h2>References</h2>
<div class="tiles">
    <?php foreach ($references as $reference): ?>
        <?php Page::picture($reference['file'], 'Reference picture') ?>
    <?php endforeach ?>
</div>
<?php endif ?>

<form method="post" class="actions">
    <?php Page::formToken($app->auth) ?>
    <a class="button" href="entry.php?id=<?= (int) $id ?>">Edit</a>
    <?php if ($drawing['hidden_at']): ?>
    <button name="do" value="show">Show this entry again</button>
    <?php else: ?>
    <button name="do" value="hide">Hide this entry</button>
    <?php endif ?>
</form>
<?php
Page::end();
