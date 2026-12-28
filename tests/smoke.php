<?php

declare(strict_types=1);

// Plain-PHP smoke tests, in the same style as trilium-daily-note-toolkit.
// Uses a temporary database and never contacts ntfy. Run with: php tests/smoke.php

require_once __DIR__ . '/../vendor/autoload.php';

use Kjgcoop\DrawAndLog\App;
use Kjgcoop\DrawAndLog\Auth;
use Kjgcoop\DrawAndLog\Config;
use Kjgcoop\DrawAndLog\SetupException;

$failures = 0;
$tempDirs = [];

function check(string $label, mixed $actual, mixed $expected): void
{
    global $failures;
    if ($actual === $expected) {
        echo "ok   - $label\n";
    } else {
        $failures++;
        echo "FAIL - $label\n";
        echo '       expected: ' . var_export($expected, true) . "\n";
        echo '       actual:   ' . var_export($actual, true) . "\n";
    }
}

/** @param array<string, string> $overrides */
function config(string $dir, array $overrides = []): Config
{
    return Config::fromArray($overrides + [
        'APP_URL' => 'https://draw.example.com/',
        'SEND_AT' => '09:00',
        'TIMEZONE' => 'America/Los_Angeles',
        'PASSWORD_HASH' => password_hash('secret', PASSWORD_BCRYPT, ['cost' => 4]),
        'NTFY_URL' => 'https://ntfy.example.com',
        'NTFY_TOPIC' => 'topic',
    ], $dir);
}

function app(string $prompts = ''): App
{
    global $tempDirs;
    $dir = sys_get_temp_dir() . '/draw-and-log-' . bin2hex(random_bytes(6));
    mkdir($dir);
    $tempDirs[] = $dir;
    $app = new App(config($dir));
    $app->prompts->addLines($prompts);

    return $app;
}

/** Sends the prompt for a date, without a real notification. */
function send(App $app, string $date): array
{
    $day = $app->days->getOrCreate($date);
    $app->days->markSent($day);

    return $app->days->find($day['id']);
}

function dates(int $count): array
{
    $dates = [];
    for ($i = 0; $i < $count; $i++) {
        $dates[] = date('Y-m-d', strtotime("2026-12-28 +$i days"));
    }

    return $dates;
}

// --- The list ---
$app = app();
check('adding: one per line, ignoring blanks and duplicates', $app->prompts->addLines("a teapot\r\n\n  a cat \na teapot\n"), 2);
check('picking: an empty list gives nothing', app()->days->getOrCreate('2026-12-28'), null);

// --- Picking ---
$ok = true;
for ($run = 0; $run < 50; $run++) {
    $app = app("a\nb\nc\nd");
    $sent = array_map(static fn ($d) => send($app, $d)['prompt_text'], dates(12));
    foreach (array_chunk($sent, 4) as $pass) {
        $ok = $ok && count(array_unique($pass)) === 4;
    }
    for ($i = 1; $i < 12; $i++) {
        $ok = $ok && $sent[$i] !== $sent[$i - 1];
    }
}
check('picking: goes through the whole list before repeating, never twice in a row', $ok, true);

$app = app('only one');
check('picking: a one-item list repeats', array_map(static fn ($d) => send($app, $d)['prompt_text'], dates(2)), ['only one', 'only one']);

$app = app("a\nb");
$first = $app->days->getOrCreate('2026-12-28');
check('picking: asking again on the same day gives the same prompt', $app->days->getOrCreate('2026-12-28')['id'], $first['id']);
check('picking: an unsent prompt is not current', $app->days->current(), null);

$app = app("a\nb");
$app->prompts->setActive($app->prompts->all()[0]['id'], false);
$left = $app->prompts->all()[0]['text'];
check('picking: retired prompts are never chosen', array_map(static fn ($d) => send($app, $d)['prompt_text'], dates(3)), [$left, $left, $left]);

// --- Sleep ---
$app = app("a\nb\nc\nd\ne");
$day = send($app, '2026-12-28');
check('sleep: accepts the current token', $app->days->sleep($day['token']), true);
$next = send($app, '2026-12-29');
check('sleep: the same prompt comes back tomorrow', $next['prompt_text'], $day['prompt_text']);
check('sleep: only lasts one night', send($app, '2026-12-30')['prompt_text'] === $day['prompt_text'], false);
check('sleep: old tokens stop working', $app->days->sleep($day['token']), false);
check('sleep: made-up tokens do not work', $app->days->sleep('nope'), false);

$app = app("a\nb");
$day = send($app, '2026-12-28');
$app->days->sleep($day['token']);
check('sleep: still comes back if a day is missed', send($app, '2026-12-31')['prompt_text'], $day['prompt_text']);

$app = app("a\nb");
$day = send($app, '2026-12-28');
$app->days->sleep($day['token']);
$app->drawings->add('2026-12-28', $day['id'], 'Found time after all');
check('sleep: drawing it anyway means a new prompt tomorrow', send($app, '2026-12-29')['prompt_text'] === $day['prompt_text'], false);

$app = app("a\nb");
$day = send($app, '2026-12-28');
$app->days->sleep($day['token']);
$app->drawings->add('2026-12-28', null, '');
check('sleep: drawing something else leaves it asleep', send($app, '2026-12-29')['prompt_text'], $day['prompt_text']);

// --- Extra prompts while testing ---
$app = app("a\nb\nc");
$day = send($app, '2026-12-28');
$before = [$app->db->rows('SELECT * FROM days'), $app->db->rows('SELECT * FROM prompts')];
$extras = [];
for ($i = 0; $i < 30; $i++) {
    $extra = $app->prompts->pickExtra($day['prompt_id']);
    $extras[$extra['text']] = true;
}
check('extras: never the official prompt', isset($extras[$day['prompt_text']]), false);
check('extras: leave no trace', [$app->db->rows('SELECT * FROM days'), $app->db->rows('SELECT * FROM prompts')], $before);
$message = $app->ntfy->extraMessage($extra);
check('extras: labelled, with nothing to tap', [$message['title'], isset($message['actions']), isset($message['click'])], ['Test prompt (not logged)', false, false]);
check('extras: a one-item list has none', app('a')->prompts->pickExtra(1), null);

// --- Drawings ---
$app = app('a teapot');
$day = send($app, '2026-12-28');
$app->drawings->add('2026-12-28', $day['id'], ' one ');
$app->drawings->add('2026-12-28', null, 'two');
$log = $app->drawings->recent();
check('drawings: more than one a day', array_column($log, 'note'), ['two', 'one']);
check('drawings: know whether they came from the prompt', array_column($log, 'prompt_text'), [null, 'a teapot']);

// --- Notification ---
$message = $app->ntfy->promptMessage($day);
check('notification: shows the prompt', $message['message'], 'a teapot');
check('notification: has three buttons', array_column($message['actions'], 'label'), ['I drew this', 'Something else', 'Sleep']);
check('notification: words only means no attachment', isset($message['attach']), false);
check('notification: "I drew this" opens the form', $message['actions'][0]['url'], "https://draw.example.com/entry.php?day={$day['id']}");

// --- Images ---
$photo = tempnam(sys_get_temp_dir(), 'dal');
imagepng(imagecreatetruecolor(3200, 800), $photo);
$name = $app->images->store($photo);
$sizes = static fn (App $app, string $name) => array_map(
    static fn ($size) => array_slice(getimagesize($app->images->path($name, $size)), 0, 3),
    ['full', 'screen', 'thumb']
);
$expected = [[3200, 800, IMAGETYPE_JPEG], [1600, 400, IMAGETYPE_JPEG], [400, 100, IMAGETYPE_JPEG]];
check('images: kept as JPEG in three sizes', $sizes($app, $name), $expected);
array_map(unlink(...), glob(dirname($app->images->path($name, 'thumb')) . '/*'));
check('images: a missing thumbnail is made again', $sizes($app, $name), $expected);

// --- Originals ---
$kept = $app->images->storeWithOriginal($photo);
check('originals: exactly what was uploaded', md5_file($app->images->originalPath($kept['original'])), md5_file($photo));
check('originals: have smaller copies', $sizes($app, $kept['file']), [$expected[1], $expected[1], $expected[2]]);
$tiny = new App(config($app->config->dataDir, ['IMAGE_MAX_MEGAPIXELS' => '1']));
$big = $tiny->images->storeWithOriginal($photo);
check('originals: kept even when too big to preview', [$tiny->images->originalPath($big['original']) !== null, $tiny->images->path($big['file']), $tiny->images->isTooBigToShow($big['file'])], [true, null, true]);
check('originals: raising the limit makes the preview', $sizes($app, $big['file']), [$expected[1], $expected[1], $expected[2]]);
$log = app('a teapot');
$day = send($log, '2026-12-28');
$other = $log->drawings->add('2026-12-28', null, '');
$log->drawings->add('2026-12-28', $day['id'], '');
$log->drawings->add('2026-12-31', $day['id'], '');
$log->drawings->add('2027-01-01', null, '');
$counts = [
    '2026-12-28' => ['prompt' => 1, 'other' => 1],
    '2026-12-31' => ['prompt' => 1, 'other' => 0],
];
check('calendar: counts each kind, by the day it was drawn', $log->drawings->countsFor('2026-12'), $counts);
$log->drawings->update($other, '2026-12-29', ' moved ');
$row = $log->drawings->find($other);
check('drawings: can be edited', [$row['drawn_on'], $row['note']], ['2026-12-29', 'moved']);
$log->drawings->update($other, '2026-12-28', '');

// --- A drawing's pictures ---
$second = tempnam(sys_get_temp_dir(), 'dal');
imagepng(imagecreatetruecolor(500, 700), $second);
check('pictures: a drawing can have several', [$log->drawings->addImage($other, $photo), $log->drawings->addImage($other, $second)], [true, true]);
[$a, $b] = $log->drawings->images($other);
check('pictures: the first one represents the drawing', $log->drawings->find($other)['image'], $a['file']);
$log->drawings->updateImage($other, $a['id'], ' a note ', true);
check('pictures: hiding one keeps its files', [$log->drawings->find($other)['image'], $log->images->originalPath($a['original']) !== null], [$b['file'], true]);
check('pictures: have their own notes', array_column($log->drawings->images($other), 'note'), ['a note', '']);
$log->drawings->updateImage($other + 1, $b['id'], 'wrong drawing', true);
check('pictures: can only be changed through their own drawing', $log->drawings->images($other)[1]['note'], '');
check('pictures: the same file again is skipped, and shown if hidden', [
    $log->drawings->addImage($other, $photo), $log->drawings->find($other)['image'], count($log->drawings->images($other)),
], [false, $a['file'], 2]);
check('pictures: a skipped one keeps its note, unless there is a new one', [
    $log->drawings->images($other)[0]['note'],
    $log->drawings->addImage($other, $photo, ' newer '),
    $log->drawings->images($other)[0]['note'],
], ['a note', false, 'newer']);
$cover = static fn () => $log->drawings->coversFor('2026-12')['2026-12-28']['id'] ?? null;
check('cover: the first picture, unless you choose', $cover(), $a['id']);
$log->drawings->setCover('2026-12-28', $b['id']);
check('cover: the one you chose', $cover(), $b['id']);
$log->drawings->setCover('2026-12-27', $a['id']);
$log->drawings->setCover('2026-12-28', 999);
check("cover: can't be from another day, or made up", [count($log->db->rows('SELECT * FROM covers')), $cover()], [1, $b['id']]);
$log->drawings->updateImage($other, $b['id'], '', true);
check('cover: hiding it goes back to the first', $cover(), $a['id']);
$log->drawings->updateImage($other, $b['id'], '', false);
$log->drawings->update($other, '2026-12-30', '');
check('cover: moving it leaves the old day without', [$cover(), $log->drawings->coversFor('2026-12')['2026-12-30']['id']], [null, $a['id']]);
$log->drawings->update($other, '2026-12-28', '');
$log->drawings->setHidden($other, true);
check('drawings: hidden ones leave the calendar and lists', [
    $log->drawings->countsFor('2026-12')['2026-12-28'], in_array($other, array_column($log->drawings->recent(), 'id'), true),
], [['prompt' => 1, 'other' => 0], false]);
$log->drawings->setHidden($other, false);
check('drawings: can be shown again', $log->drawings->countsFor('2026-12'), $counts);

// --- References ---
$refs = $log->references;
check('references: added to a drawing', $refs->addTo($other, $second), true);
$another = $log->drawings->add('2026-12-29', $day['id'], '');
$files = static fn () => count(glob($log->config->dataDir . '/images/*.jpg'));
$before = $files();
check('references: the same file again is stored once, but linked to both', [
    $refs->addTo($another, $second), $files(), count($refs->all()), array_column($refs->usedIn(1), 'id'),
], [false, $before, 1, [$another, $other]]);
$refs->choose($another, []);
check('references: unlinking keeps the picture', [$refs->of($another), count($refs->all()), $refs->all()[0]['uses']], [[], 1, 1]);
$refs->choose($another, [1, 1, 999]);
check('references: can be used again, and made-up ones are ignored', array_column($refs->of($another), 'id'), [1]);
$refs->setHidden(1, true);
check('references: hiding one keeps it on its drawings', [$refs->all()[0]['hidden_at'] !== null, count($refs->of($another))], [true, 1]);
unlink($second);

check('images: paths outside the folder are refused', $app->images->path('../../.env'), null);
parse_str($app->images->signedQuery($name), $link);
check('images: signed link works', $app->images->isSigned($link['f'], (int) $link['e'], $link['s']), true);
check('images: signed link only covers that image', $app->images->isSigned(str_repeat('0', 32) . '.jpg', (int) $link['e'], $link['s']), false);
check('images: extending the expiry breaks the link', $app->images->isSigned($link['f'], (int) $link['e'] + 1, $link['s']), false);
file_put_contents($photo, '<?php echo "not an image";');
try {
    $app->images->store($photo);
    $refused = false;
} catch (InvalidArgumentException) {
    $refused = true;
}
check('images: other files are refused', $refused, true);
unlink($photo);

// --- Picture prompts and editing ---
$app = app("a teapot\na cat");
$file = tempnam(sys_get_temp_dir(), 'dal');
imagepng(imagecreatetruecolor(300, 200), $file);
check('prompts: the same picture is only added once', [$app->prompts->addImage($file), $app->prompts->addImage($file)], [true, false]);
unlink($file);
$pictures = $app->prompts->wordless(10);
check('prompts: pictures without words can be found', [count($pictures), $app->prompts->countWordless()], [1, 1]);
$app->prompts->setText($pictures[0]['id'], ' a hill ');
check('prompts: words can be added later', [$app->prompts->find($pictures[0]['id'])['text'], $app->prompts->countWordless()], ['a hill', 0]);
$day = send($app, '2026-12-28');
$app->prompts->setText($day['prompt_id'], 'changed');
check('prompts: editing leaves history alone', $app->days->find($day['id'])['prompt_text'], $day['prompt_text']);
$app = app("a teapot\na cat");
$file = tempnam(sys_get_temp_dir(), 'dal');
imagepng(imagecreatetruecolor(300, 200), $file);
$day = send($app, '2026-12-28');
$app->prompts->setImage($day['prompt_id'], $file);
$prompt = $app->prompts->find($day['prompt_id']);
check('prompts: a picture can be added later', [$app->images->path($prompt['image']) !== null, $prompt['text']], [true, $day['prompt_text']]);
check('prompts: adding a picture leaves history alone', $app->days->find($day['id'])['prompt_image'], null);
foreach ([$day['prompt_id'] => 'replaced', 3 - $day['prompt_id'] => 'shared by two prompts'] as $id => $what) {
    try {
        $app->prompts->setImage($id, $file);
        $refused = false;
    } catch (InvalidArgumentException) {
        $refused = true;
    }
    check("prompts: a picture can't be $what", $refused, true);
}
unlink($file);
$app = app("a teapot\na cat");
foreach (['' => 'emptied', 'a cat' => 'made the same as another'] as $text => $what) {
    try {
        $app->prompts->setText(1, $text);
        $refused = false;
    } catch (InvalidArgumentException) {
        $refused = true;
    }
    check("prompts: one without a picture can't be $what", $refused, true);
}

// --- Login redirects ---
check('login: returns to our own pages', Auth::safeNext('entry.php?day=3'), 'entry.php?day=3');
check('login: never leaves the site', Auth::safeNext('https://evil.example.com/'), 'index.php');
check('login: never leaves the site (protocol-relative)', Auth::safeNext('//evil.example.com/a.php'), 'index.php');

// --- Config ---
foreach (['SEND_AT' => '9:00', 'PASSWORD_HASH' => 'plain text', 'NTFY_TOPIC' => 'has spaces', 'TIMEZONE' => 'Mars/Olympus', 'IMAGE_MAX_SIDE' => '1,600'] as $key => $bad) {
    try {
        config('/tmp', [$key => $bad]);
        $refused = false;
    } catch (SetupException) {
        $refused = true;
    }
    check("config: refuses a bad $key", $refused, true);
}

check('config: testing is off unless asked for', [config('/tmp')->testing, config('/tmp', ['TESTING' => '1'])->testing], [false, true]);
$images = static fn (Config $c) => [$c->imageKeepSide, $c->imageMaxSide, $c->imageMaxMegapixels, $c->imageLinkDays];
check('config: image settings have defaults', $images(config('/tmp')), [3840, 1600, 60, 2]);
check('config: image settings can be changed', $images(config('/tmp', [
    'IMAGE_KEEP_SIDE' => '5000', 'IMAGE_MAX_SIDE' => '2400', 'IMAGE_MAX_MEGAPIXELS' => '200', 'IMAGE_LINK_DAYS' => '5',
])), [5000, 2400, 200, 5]);
check('config: NTFY_TOPIC can be left empty', config('/tmp', ['NTFY_TOPIC' => ''])->ntfyTopic, '');

foreach ($tempDirs as $dir) {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($dir);
}

echo $failures ? "\n$failures failed\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
