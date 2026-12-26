<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use Kjgcoop\DrawAndLog\App;
use Kjgcoop\DrawAndLog\Config;
use Kjgcoop\DrawAndLog\Page;
use Kjgcoop\DrawAndLog\SetupException;

try {
    return new App(Config::fromFile(__DIR__ . '/.env', __DIR__ . '/data'));
} catch (SetupException $e) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e->getMessage() . "\n");
    } else {
        error_log('draw-and-log: ' . $e->getMessage());
        http_response_code(500);
        Page::start('Setup needed', nav: false);
        echo '<p class="error" role="alert">', Page::e($e->getMessage()), "</p>\n";
        Page::end();
    }
    exit(1);
}
