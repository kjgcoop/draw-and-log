<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Page;
use Kjgcoop\DrawAndLog\Uploads;

// One form for three jobs. Nothing is recorded until it's saved.
//
//   log.php?day=ID     "I drew this": a drawing of that day's prompt
//   log.php            "Something else" (?date=YYYY-MM-DD fills in the date)
//   log.php?id=ID      change a drawing
//
// The form posts back to the same address, so these survive an upload that's
// too large, when PHP throws away everything that was in the form.
//
// With app.js, the form arrives without its pictures and with ajax=1. The
// answer is JSON saying which drawing to attach them to, through upload.php.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$drawing = isset($_GET['id']) ? $app->drawings->find((int) $_GET['id']) : null;
$dayId = $drawing ? $drawing['day_id'] : (isset($_GET['day']) ? (int) $_GET['day'] : null);
$day = $dayId !== null ? $app->days->find($dayId) : null;

if ((isset($_GET['id']) && !$drawing) || ($dayId !== null && !$day)) {
    Page::notFound('That entry does not exist.');
}

$error = '';
$date = $drawing['drawn_on'] ?? $day['date'] ?? Page::validDate($_GET['date'] ?? null) ?? $app->today();
$note = $drawing['note'] ?? '';
$ajax = isset($_POST['ajax']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST) {
    $error = 'Those photos are larger than the server allows, so nothing was saved. ' . Page::uploadHint();
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $app->auth->requireFormToken();

    $note = is_string($_POST['note'] ?? null) ? $_POST['note'] : '';
    $postedDate = Page::validDate($_POST['drawn_on'] ?? null);
    if ($postedDate === null) {
        $error = 'Please choose a date.';
    } elseif ($postedDate > $app->today()) {
        $error = "That date hasn't happened yet.";
    } else {
        $date = $postedDate;
        if ($drawing) {
            $id = $drawing['id'];
            $app->drawings->update($id, $date, $note);
            $imageNotes = is_array($_POST['image_note'] ?? null) ? $_POST['image_note'] : [];
            foreach ($imageNotes as $imageId => $imageNote) {
                $app->drawings->updateImage($id, (int) $imageId, is_string($imageNote) ? $imageNote : '', isset($_POST['hide_image'][$imageId]));
            }
        } else {
            $id = $app->drawings->add($date, $dayId, $note);
        }

        $next = "drawing.php?id=$id&saved=1";
        if ($ajax) {
            header('Content-Type: application/json');
            echo json_encode(['drawing' => $id, 'next' => $next], JSON_THROW_ON_ERROR);
            exit;
        }

        set_time_limit(180);
        $result = Uploads::each('photos', fn (string $path) => $app->drawings->addImage($id, $path));
        if (!$result['errors']) {
            header("Location: $next", true, 303);
            exit;
        }
        // The entry was saved, so go on from there rather than making a second one.
        Page::start('Some photos were refused');
        foreach ($result['errors'] as $message) {
            echo '<p class="error" role="alert">', Page::e($message), "</p>\n";
        }
        echo '<p>Everything else was saved. <a href="log.php?id=', $id, '">Add more photos</a> or <a href="', Page::e($next), "\">see the entry</a>.</p>\n";
        Page::end();
        exit;
    }
}

if ($ajax) {
    http_response_code(422);
    header('Content-Type: application/json');
    echo json_encode(['error' => $error], JSON_THROW_ON_ERROR);
    exit;
}

$images = $drawing ? $app->drawings->images($drawing['id']) : [];

Page::start($drawing ? 'Edit drawing' : ($day ? 'I drew this' : 'I drew something else'));
if ($day) {
    Page::prompt($day['prompt_text'], $day['prompt_image']);
}
?>
<?php if ($error): ?>
<p class="error" role="alert"><?= Page::e($error) ?></p>
<?php endif ?>
<form <?= Page::uploadForm() ?> data-save>
    <?php Page::formToken($app->auth) ?>
    <?php foreach ($images as $image): ?>
    <div class="edit-image">
        <?php Page::picture($image['file'], Page::alt($image), original: $image['original']) ?>
        <div>
            <label>About this picture (optional)
                <textarea name="image_note[<?= (int) $image['id'] ?>]" rows="2"><?= Page::e($image['note']) ?></textarea>
            </label>
            <label class="check"><input type="checkbox" name="hide_image[<?= (int) $image['id'] ?>]" value="1"<?= $image['hidden_at'] ? ' checked' : '' ?>> Hide this picture</label>
        </div>
    </div>
    <?php endforeach ?>
    <label><?= $images ? 'Add more photos' : 'Photos (optional)' ?> <small><?= Page::e(Page::uploadHint()) ?></small>
        <input type="file" name="photos[]" data-kind="drawing" accept="image/*" multiple>
    </label>
    <label>Notes (optional)
        <textarea name="note" rows="4"><?= Page::e($note) ?></textarea>
    </label>
    <label>When
        <input type="date" name="drawn_on" value="<?= Page::e($date) ?>" max="<?= Page::e($app->today()) ?>" required>
    </label>
    <button class="primary">Save</button>
</form>
<?php
Page::end();
