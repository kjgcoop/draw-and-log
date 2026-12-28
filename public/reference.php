<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Images;
use Kjgcoop\DrawAndLog\Page;

// One reference picture, and the drawings that used it.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$reference = isset($_GET['id']) ? $app->references->find((int) $_GET['id']) : null;
if (!$reference) {
    Page::notFound('That reference does not exist.');
}
$id = $reference['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $app->auth->requireFormToken();
    $app->references->setHidden($id, ($_POST['do'] ?? '') === 'hide');
    header("Location: reference.php?id=$id", true, 303);
    exit;
}

Page::start('Reference');
?>
<p><a href="references.php">All references</a></p>
<?php if ($reference['hidden_at']): ?>
<p class="notice" role="status">This is hidden from the gallery. Drawings that used it still show it.</p>
<?php endif ?>
<figure>
    <?php Page::picture($reference['file'], 'Reference picture', Images::SCREEN) ?>
</figure>

<form method="post" class="actions">
    <?php Page::formToken($app->auth) ?>
    <?php if ($reference['hidden_at']): ?>
    <button name="do" value="show">Show in the gallery again</button>
    <?php else: ?>
    <a class="button primary" href="entry.php?ref=<?= (int) $id ?>">Use again</a>
    <button name="do" value="hide">Hide from the gallery</button>
    <?php endif ?>
</form>

<?php $drawings = $app->references->usedIn($id) ?>
<?php if ($drawings): ?>
<h2>Used for</h2>
<ul class="log">
    <?php foreach ($drawings as $drawing): ?>
    <li>
        <?php if ($drawing['image'] !== null): ?>
        <img src="<?= Page::e(Page::imageUrl($drawing['image'], 'thumb')) ?>" alt="" loading="lazy">
        <?php endif ?>
        <div>
            <a href="drawing.php?id=<?= (int) $drawing['id'] ?>"><?= Page::e(Page::niceDate($drawing['drawn_on'])) ?></a>
            <?php Page::note($drawing['note']) ?>
        </div>
    </li>
    <?php endforeach ?>
</ul>
<?php endif ?>
<?php
Page::end();
