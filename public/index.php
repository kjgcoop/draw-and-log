<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Page;

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$day = $app->days->current();
$isToday = $day && $day['date'] === $app->today();
$prompt = $day ? $app->prompts->find($day['prompt_id']) : null;
$recent = $app->drawings->recent();

Page::start($day && !$isToday ? 'Latest prompt' : "Today's prompt");
?>
<?php if (!$app->ntfy->isConfigured()): ?>
<p class="error">Notifications are off: <code>NTFY_TOPIC</code> isn't set in <code>.env</code>. Prompts won't go out until it is.</p>
<?php endif ?>

<?php if ($app->config->testing): ?>
<p class="error">Testing is on: a prompt goes out every time cron runs, and only the first one each day is recorded. Set <code>TESTING=0</code> in <code>.env</code> to go back to one a day.</p>
<?php endif ?>

<?php if ($day): ?>
    <?php if (!$isToday): ?>
<p class="quiet">From <?= Page::e(Page::niceDate($day['date'])) ?>. The next one goes out at <?= Page::e($app->config->sendAt) ?>.</p>
    <?php endif ?>
    <?php Page::prompt($day['prompt_text'], $day['prompt_image']) ?>
<div class="actions">
    <a class="button primary" href="entry.php?day=<?= (int) $day['id'] ?>">I drew this</a>
    <a class="button" href="entry.php">I drew something else</a>
    <?php if ($prompt['sleep_until']): ?>
    <p class="quiet">Sleeping until <?= Page::e(Page::niceDate($prompt['sleep_until'])) ?>.</p>
    <?php elseif ($prompt['active']): ?>
    <form method="post" action="sleep.php">
        <input type="hidden" name="token" value="<?= Page::e($day['token']) ?>">
        <input type="hidden" name="from_page" value="1">
        <button>Sleep till tomorrow</button>
    </form>
    <?php endif ?>
</div>
<?php else: ?>
<p>No prompt has gone out yet. <a href="prompts.php">Add some prompts</a>, and the first will arrive at <?= Page::e($app->config->sendAt) ?>.</p>
<a class="button" href="entry.php">I drew something anyway</a>
<?php endif ?>

<?php if ($recent): ?>
<h2>Recent drawings</h2>
<ul class="log">
    <?php foreach ($recent as $drawing): ?>
    <li>
        <?php if ($drawing['image'] !== null): ?>
        <img src="<?= Page::e(Page::imageUrl($drawing['image'], 'thumb')) ?>" alt="" loading="lazy">
        <?php endif ?>
        <div>
        <a href="drawing.php?id=<?= (int) $drawing['id'] ?>"><?= Page::e(Page::niceDate($drawing['drawn_on'])) ?></a>
        <span class="tag <?= $drawing['day_id'] ? 'from-prompt' : 'other' ?>"><?= $drawing['day_id']
            ? 'Prompt: ' . Page::e($drawing['prompt_text'] !== '' ? $drawing['prompt_text'] : 'a picture')
            : 'Something else' ?></span>
        <?php if ($drawing['note'] !== ''): ?>
        <p><?= nl2br(Page::e($drawing['note'])) ?></p>
        <?php endif ?>
        </div>
    </li>
    <?php endforeach ?>
</ul>
<?php endif ?>
<?php
Page::end();
