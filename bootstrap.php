<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use Kjgcoop\DrawAndLog\App;
use Kjgcoop\DrawAndLog\Config;

return new App(Config::fromFile(__DIR__ . '/.env', __DIR__ . '/data'));
