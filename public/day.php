<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Page;

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$date = Page::validDate($_GET['date'] ?? null);
if ($date === null) {
    header('Location: calendar.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $app->auth->requireFormToken();
    $app->drawings->setCover($date, (int) ($_POST['cover'] ?? 0));
    header("Location: day.php?date=$date#cover", true, 303);
    exit;
}

$day = $app->days->onDate($date);
$all = $app->drawings->onDate($date);
$drawings = array_filter($all, static fn ($drawing) => $drawing['hidden_at'] === null);
$hidden = array_filter($all, static fn ($drawing) => $drawing['hidden_at'] !== null);
$visibleImages = [];
foreach ($drawings as $drawing) {
    $visibleImages[$drawing['id']] = array_values(array_filter(
        $app->drawings->images($drawing['id']),
        static fn ($image) => $image['hidden_at'] === null
    ));
}
$drewPrompt = $day && in_array($day['id'], array_column($drawings, 'day_id'), true);

Page::start(Page::niceDate($date));
?>
<p><a href="calendar.php?month=<?= Page::e(substr($date, 0, 7)) ?>">Back to the month</a></p>

<?php if ($day && !$drewPrompt): ?>
<h2>The prompt</h2>
    <?php Page::prompt($day['prompt_text'], $day['prompt_image']) ?>
<?php elseif (!$day): ?>
<p class="quiet">No prompt went out on this day.</p>
<?php endif ?>

<?php foreach ($drawings as $drawing): ?>
<section class="entry">
    <?php Page::drawing($drawing, $visibleImages[$drawing['id']]) ?>
    <p class="links">
        <a href="drawing.php?id=<?= (int) $drawing['id'] ?>">Details</a>
        <a href="entry.php?id=<?= (int) $drawing['id'] ?>">Edit</a>
    </p>
</section>
<?php endforeach ?>

<?php if (!$drawings): ?>
<p class="quiet">No drawings logged.</p>
<?php endif ?>

<?php $choices = array_merge(...array_values($visibleImages)) ?>
<?php if (count($choices) > 1): ?>
    <?php $coverId = $app->drawings->coversFor(substr($date, 0, 7))[$date]['id'] ?>
<h2 id="cover">Cover picture</h2>
<p class="quiet">Tap the one to show on the calendar.</p>
<form method="post" class="tiles">
    <?php Page::formToken($app->auth) ?>
    <?php foreach ($choices as $image): ?>
    <button name="cover" value="<?= (int) $image['id'] ?>" aria-pressed="<?= $image['id'] === $coverId ? 'true' : 'false' ?>">
        <img src="<?= Page::e(Page::imageUrl($image['file'], 'thumb')) ?>" alt="<?= Page::e(Page::alt($image)) ?>">
    </button>
    <?php endforeach ?>
</form>
<?php endif ?>

<?php if ($date <= $app->today()): ?>
<h2>Log another drawing</h2>
<div class="actions">
    <?php if ($day): ?>
    <a class="button" href="entry.php?day=<?= (int) $day['id'] ?>">I drew the prompt</a>
    <?php endif ?>
    <a class="button" href="entry.php?date=<?= Page::e($date) ?>">I drew something else</a>
</div>
<?php endif ?>

<?php if ($hidden): ?>
<details>
    <summary>Hidden entries (<?= count($hidden) ?>)</summary>
    <ul>
        <?php foreach ($hidden as $drawing): ?>
        <li><a href="drawing.php?id=<?= (int) $drawing['id'] ?>"><?= $drawing['day_id'] ? 'The prompt' : 'Something else' ?></a> <?= Page::e($drawing['note']) ?></li>
        <?php endforeach ?>
    </ul>
</details>
<?php endif ?>
<?php
Page::end();
