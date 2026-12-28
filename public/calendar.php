<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Page;

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$today = $app->today();
$requested = $_GET['month'] ?? '';
$first = new DateTimeImmutable(
    Page::validDate(is_string($requested) ? "$requested-01" : null) ?? substr($today, 0, 7) . '-01'
);
$month = $first->format('Y-m');
$counts = $app->drawings->countsFor($month);
$covers = $app->drawings->coversFor($month);

// Sunday-first weeks, padded with nulls so that every row has seven cells.
$cells = array_fill(0, (int) $first->format('w'), null);
for ($i = 1; $i <= (int) $first->format('t'); $i++) {
    $cells[] = sprintf('%s-%02d', $month, $i);
}
$cells = array_pad($cells, (int) ceil(count($cells) / 7) * 7, null);

Page::start($first->format('F Y'));
?>
<div class="months">
    <a href="calendar.php?month=<?= $first->modify('-1 month')->format('Y-m') ?>">&larr; <?= $first->modify('-1 month')->format('M') ?></a>
    <?php if ($month < substr($today, 0, 7)): ?>
    <a href="calendar.php?month=<?= $first->modify('+1 month')->format('Y-m') ?>"><?= $first->modify('+1 month')->format('M') ?> &rarr;</a>
    <?php endif ?>
</div>

<table class="calendar">
    <thead>
        <tr>
            <?php foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $weekday): ?>
            <th scope="col"><abbr title="<?= $weekday ?>"><?= substr($weekday, 0, 2) ?></abbr></th>
            <?php endforeach ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach (array_chunk($cells, 7) as $week): ?>
        <tr>
            <?php foreach ($week as $date): ?>
            <td>
                <?php
                if ($date !== null) {
                    $number = (int) substr($date, 8);
                    $count = $counts[$date] ?? ['prompt' => 0, 'other' => 0];
                    $total = $count['prompt'] + $count['other'];
                    $class = match (true) {
                        $total === 0 => '',
                        $count['other'] === 0 => 'drew drew-prompt',
                        $count['prompt'] === 0 => 'drew drew-other',
                        default => 'drew drew-both',
                    };
                    // The circles and frames are only colors, so spell them out for screen readers.
                    $label = Page::niceDate($date) . ($total === 0 ? '' : ': ' . implode(' and ', array_filter([
                        $count['prompt'] ? 'drew the prompt' : '',
                        $count['other'] ? 'drew something else' : '',
                    ])) . ($total > 1 ? ", $total drawings" : ''));

                    if ($date > $today) {
                        echo '<span class="future">', $number, '</span>';
                    } else {
                        $cover = $covers[$date] ?? null;
                        printf(
                            '<a href="day.php?date=%s" class="%s" aria-label="%s"%s>%s<span class="number">%d</span>%s</a>',
                            $date,
                            trim($class . ($cover ? ' framed' : '') . ($date === $today ? ' today' : '')),
                            Page::e($label),
                            $date === $today ? ' aria-current="date"' : '',
                            $cover ? '<img src="' . Page::e(Page::imageUrl($cover['file'], 'thumb')) . '" alt="">' : '',
                            $number,
                            $total > 1 ? '<span class="count">' . $total . '</span>' : ''
                        );
                    }
                }
                ?>
            </td>
            <?php endforeach ?>
        </tr>
        <?php endforeach ?>
    </tbody>
</table>

<ul class="legend">
    <li><i class="drew-prompt"></i> The prompt</li>
    <li><i class="drew-other"></i> Something else</li>
    <li><i class="drew-both"></i> Both</li>
</ul>
<?php
Page::end();
