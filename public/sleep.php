<?php

declare(strict_types=1);

// Called directly by the Sleep button on the notification, so there's no login.
// The token authorizes this one action, for the current prompt only.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

$token = $_POST['token'] ?? '';
$worked = is_string($token) && $app->days->sleep($token);

if (isset($_POST['from_page'])) {
    header('Location: index.php', true, 303);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
http_response_code($worked ? 200 : 410);
echo $worked ? 'See you tomorrow.' : 'That prompt is no longer current.';
