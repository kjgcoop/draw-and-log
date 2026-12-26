<?php

declare(strict_types=1);

// Checks that ntfy reaches your phone, without using up a prompt.
//
//   php bin/test-notification.php            words only
//   php bin/test-notification.php --picture  with the newest picture prompt

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';

$image = null;
if (in_array('--picture', $argv, true)) {
    $image = array_values(array_filter(array_column($app->prompts->all(), 'image')))[0] ?? null;
    if ($image === null) {
        fwrite(STDERR, "Add a picture prompt first.\n");
        exit(1);
    }
}

try {
    $app->ntfy->publish([
        'title' => 'Draw and Log test',
        'message' => 'If you can read this, notifications work.',
        'click' => $app->config->appUrl . '/index.php',
    ] + $app->ntfy->attachment($image));
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
echo "Sent. Check your phone.\n";
