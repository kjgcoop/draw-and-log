<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Uploads;

// Takes one picture at a time from app.js, and answers in JSON:
//
//   {"added": true}      or false, if that file was already there
//   {"error": "..."}     with a message to show next to the file's name
//
// Fields: form_token, file, note (only used for drawings), kind (prompt, drawing or reference), and drawing (its
// ID, for the last two).

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';

$answer = static function (array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};

if (!$app->auth->isLoggedIn()) {
    $answer(['error' => 'You need to log in again.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $answer(['error' => 'Only POST works here.'], 405);
}
if (!$_POST) {
    // PHP throws the whole form away when an upload exceeds post_max_size.
    $answer(['error' => 'That image is larger than the server allows.'], 413);
}
$app->auth->requireFormToken();

// A huge picture can take a while to shrink.
set_time_limit(180);

$drawing = isset($_POST['drawing']) ? $app->drawings->find((int) $_POST['drawing']) : null;
$kind = $_POST['kind'] ?? '';
$note = is_string($_POST['note'] ?? null) ? $_POST['note'] : '';
$add = match (true) {
    $kind === 'prompt' => $app->prompts->addImage(...),
    $kind === 'drawing' && $drawing !== null => fn (string $path) => $app->drawings->addImage($drawing['id'], $path, $note),
    $kind === 'reference' && $drawing !== null => fn (string $path) => $app->references->addTo($drawing['id'], $path),
    default => $answer(['error' => 'There is nowhere to put that picture.'], 400),
};

try {
    $result = Uploads::each('file', $add);
} catch (Throwable $e) {
    error_log('draw-and-log: ' . $e);
    $answer(['error' => "The server couldn't save it. Its log says why."], 500);
}
if ($result['errors']) {
    $answer(['error' => $result['errors'][0]['message']], 422);
}
if (!$result['added'] && !$result['skipped']) {
    $answer(['error' => 'No picture arrived.'], 422);
}
$answer(['added' => $result['added'] === 1]);
