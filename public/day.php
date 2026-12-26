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

$day = $app->days->onDate($date);
$drawings = $app->drawings->onDate($date);
$drewPrompt = $day && in_array($day['id'], array_column($drawings, 'day_id'), true);

Page::start(Page::niceDate($date));
?>
<?php if (isset($_GET['saved'])): ?>
<p class="notice" role="status">Saved. Nice work!</p>
<?php elseif (isset($_GET['deleted'])): ?>
<p class="notice" role="status">Deleted.</p>
<?php endif ?>
<p><a href="calendar.php?month=<?= Page::e(substr($date, 0, 7)) ?>">Back to the month</a></p>

<?php if ($day && !$drewPrompt): ?>
<h2>The prompt</h2>
    <?php Page::prompt($day['prompt_text'], $day['prompt_image']) ?>
<?php elseif (!$day): ?>
<p class="quiet">No prompt went out on this day.</p>
<?php endif ?>

<?php foreach ($drawings as $drawing): ?>
<section class="entry">
    <?php Page::drawing($drawing) ?>
    <a href="log.php?id=<?= (int) $drawing['id'] ?>">Edit</a>
</section>
<?php endforeach ?>

<?php if (!$drawings): ?>
<p class="quiet">No drawings logged.</p>
<?php endif ?>

<?php if ($date <= $app->today()): ?>
<h2>Log another drawing</h2>
<div class="actions">
    <?php if ($day): ?>
    <a class="button" href="log.php?day=<?= (int) $day['id'] ?>">I drew the prompt</a>
    <?php endif ?>
    <a class="button" href="log.php?date=<?= Page::e($date) ?>">I drew something else</a>
</div>
<?php endif ?>
<?php
Page::end();
