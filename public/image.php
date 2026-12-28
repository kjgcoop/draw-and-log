<?php

declare(strict_types=1);

use Kjgcoop\DrawAndLog\Images;

// Serves stored images.
//
//   image.php?f=NAME.jpg                 the copy for looking at
//   image.php?f=NAME.jpg&size=thumb      a small one, for lists
//   image.php?f=NAME.jpg&size=full       the biggest re-encoded copy
//   image.php?f=NAME.ext&size=original   a drawing, exactly as uploaded
//
// You need to be logged in, except that a signed link works for the first kind
// until it expires. Notifications use those.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';

$get = array_filter($_GET, is_string(...));
$name = $get['f'] ?? '';
$size = $get['size'] ?? Images::SCREEN;
$loggedIn = $app->auth->isLoggedIn();

if (!$loggedIn && !($size === Images::SCREEN && $app->images->isSigned($name, (int) ($get['e'] ?? 0), $get['s'] ?? ''))) {
    http_response_code(404);
    exit;
}

header('X-Content-Type-Options: nosniff');

$path = $size === 'original' ? $app->images->originalPath($name) : $app->images->path($name, $size);
if (!$path && $size !== 'original' && $app->images->isTooBigToShow($name)) {
    header('Content-Type: image/svg+xml');
    header('Cache-Control: no-store');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="300" viewBox="0 0 400 300">',
        '<rect width="400" height="300" fill="#d9d5ca"/>',
        '<g font-family="sans-serif" font-size="26" fill="#23211d" text-anchor="middle">',
        '<text x="200" y="142">Too big to preview</text><text x="200" y="178">Original kept</text></g></svg>';
    exit;
}
if (!$path) {
    http_response_code(404);
    exit;
}

$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
header('Content-Type: ' . $types[pathinfo($path, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400');
readfile($path);
