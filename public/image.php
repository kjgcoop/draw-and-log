<?php

declare(strict_types=1);

// Serves stored images to you when logged in, or to anyone holding a signed
// link that hasn't expired. The notification uses the latter.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';

$get = array_filter($_GET, is_string(...));
$name = $get['f'] ?? '';
$path = $app->images->path($name);

if (!$path || !($app->auth->isLoggedIn() || $app->images->isSigned($name, (int) ($get['e'] ?? 0), $get['s'] ?? ''))) {
    http_response_code(404);
    exit;
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
readfile($path);
