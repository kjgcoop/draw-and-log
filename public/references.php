<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Page;

// Every reference picture, newest first.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$all = $app->references->all();
$shown = array_filter($all, static fn ($reference) => $reference['hidden_at'] === null);
$hidden = array_filter($all, static fn ($reference) => $reference['hidden_at'] !== null);

$tiles = static function (array $references): void {
    echo '<div class="tiles">';
    foreach ($references as $reference) {
        printf(
            '<a href="reference.php?id=%d"><img src="%s" alt="Reference from %s" loading="lazy"><span class="used">%s</span></a>',
            $reference['id'],
            Page::e(Page::imageUrl($reference['file'], 'thumb')),
            Page::e(Page::niceDate($reference['added_on'])),
            match ($reference['uses']) {
                0 => 'Not in use',
                1 => 'Used once',
                default => "Used {$reference['uses']} times",
            }
        );
    }
    echo "</div>\n";
};

Page::start('References');
if ($shown) {
    $tiles($shown);
} else {
    echo '<p class="quiet">Pictures you work from show up here. Add them when you log a drawing, under "Reference pictures".</p>';
}
?>
<?php if ($hidden): ?>
<details>
    <summary>Hidden (<?= count($hidden) ?>)</summary>
    <?php $tiles($hidden) ?>
</details>
<?php endif ?>
<?php
Page::end();
