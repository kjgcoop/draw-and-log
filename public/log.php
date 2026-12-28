<?php

declare(strict_types=1);

// This page is now entry.php, because ad blockers mistake "log.php?id=" for a
// tracker and stop app.js from posting to it. Old notifications still link here.

$query = $_SERVER['QUERY_STRING'] ?? '';
header('Location: entry.php' . ($query !== '' ? "?$query" : ''));
