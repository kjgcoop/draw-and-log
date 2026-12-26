<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Page;

// One form for three jobs. Nothing is recorded until it's saved.
//
//   log.php?day=ID     "I drew this": a drawing of that day's prompt
//   log.php            "Something else" (?date=YYYY-MM-DD fills in the date)
//   log.php?id=ID      change or delete a drawing
//
// The form posts back to the same address, so these survive an upload that's
// too large, when PHP throws away everything that was in the form.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$drawing = isset($_GET['id']) ? $app->drawings->find((int) $_GET['id']) : null;
$dayId = $drawing ? $drawing['day_id'] : (isset($_GET['day']) ? (int) $_GET['day'] : null);
$day = $dayId !== null ? $app->days->find($dayId) : null;

if ((isset($_GET['id']) && !$drawing) || ($dayId !== null && !$day)) {
    http_response_code(404);
    Page::start('Not found');
    echo '<p>That entry no longer exists.</p>';
    Page::end();
    exit;
}

$error = '';
$date = $drawing['drawn_on'] ?? $day['date'] ?? Page::validDate($_GET['date'] ?? null) ?? $app->today();
$note = $drawing['note'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST) {
    $error = 'That photo is larger than the server allows, so nothing was saved. ' . Page::uploadHint();
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $app->auth->requireFormToken();

    if ($drawing && ($_POST['do'] ?? '') === 'delete') {
        $app->drawings->delete($drawing['id']);
        header("Location: day.php?date=$date&deleted=1", true, 303);
        exit;
    }

    $note = is_string($_POST['note'] ?? null) ? $_POST['note'] : '';
    $postedDate = Page::validDate($_POST['drawn_on'] ?? null);
    if ($postedDate === null) {
        $error = 'Please choose a date.';
    } elseif ($postedDate > $app->today()) {
        $error = "That date hasn't happened yet.";
    } else {
        $date = $postedDate;
        try {
            $image = isset($_POST['remove_photo']) ? null : ($drawing['image'] ?? null);
            if (($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $image = $app->images->storeUpload($_FILES['photo']);
            }
            if ($drawing) {
                $app->drawings->update($drawing['id'], $date, $note, $image);
            } else {
                $app->drawings->add($date, $dayId, $note, $image);
            }
            header("Location: day.php?date=$date&saved=1", true, 303);
            exit;
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        }
    }
}

Page::start($drawing ? 'Edit drawing' : ($day ? 'I drew this' : 'I drew something else'));
if ($day) {
    Page::prompt($day['prompt_text'], $day['prompt_image']);
}
?>
<?php if ($error): ?>
<p class="error" role="alert"><?= Page::e($error) ?></p>
<?php endif ?>
<form method="post" enctype="multipart/form-data">
    <?php Page::formToken($app->auth) ?>
    <?php if ($drawing && $drawing['image'] !== null): ?>
    <img class="current-photo" src="image.php?f=<?= Page::e($drawing['image']) ?>" alt="Current photo">
    <label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove this photo</label>
    <?php endif ?>
    <label><?= $drawing && $drawing['image'] !== null ? 'Replace photo' : 'Photo (optional)' ?> <small><?= Page::e(Page::uploadHint()) ?></small>
        <input type="file" name="photo" accept="image/*">
    </label>
    <label>Notes (optional)
        <textarea name="note" rows="5"><?= Page::e($note) ?></textarea>
    </label>
    <label>When
        <input type="date" name="drawn_on" value="<?= Page::e($date) ?>" max="<?= Page::e($app->today()) ?>" required>
    </label>
    <button class="primary">Save</button>
</form>
<?php if ($drawing): ?>
<details>
    <summary>Delete this drawing</summary>
    <p>This removes the photo and notes from the log for good.</p>
    <form method="post">
        <?php Page::formToken($app->auth) ?>
        <button class="danger" name="do" value="delete">Delete for good</button>
    </form>
</details>
<?php endif ?>
<?php
Page::end();
