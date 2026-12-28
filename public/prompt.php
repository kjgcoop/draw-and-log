<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Images;
use Kjgcoop\DrawAndLog\Page;

// Changes one prompt's words.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';
$app->auth->requireLogin();

$prompt = isset($_GET['id']) ? $app->prompts->find((int) $_GET['id']) : null;
if (!$prompt) {
    Page::notFound('That prompt does not exist.');
}

$error = '';
$text = $prompt['text'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $app->auth->requireFormToken();
    $text = is_string($_POST['text'] ?? null) ? $_POST['text'] : '';
    try {
        $app->prompts->setText($prompt['id'], $text);
        header('Location: prompts.php', true, 303);
        exit;
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}

Page::start('Edit prompt');
if ($error) {
    echo '<p class="error" role="alert">', Page::e($error), "</p>\n";
}
if ($prompt['image'] !== null) {
    echo '<figure>';
    Page::picture($prompt['image'], 'Prompt picture', Images::SCREEN);
    echo "</figure>\n";
}
?>
<form method="post">
    <?php Page::formToken($app->auth) ?>
    <label>Words <small>Days this has already gone out on won't change.</small>
        <input type="text" name="text" value="<?= Page::e($text) ?>"<?= $prompt['image'] === null ? ' required' : '' ?>>
    </label>
    <button class="primary">Save</button>
</form>
<p><a href="prompts.php">Back to the list</a></p>
<?php
Page::end();
