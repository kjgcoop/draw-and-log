<?php

declare(strict_types=1);

// Run from cron every few minutes. It sends the day's prompt once, at or after
// SEND_AT, and says nothing otherwise. If a send fails, the next run retries.
//
//   php bin/send-daily.php           normal use
//   php bin/send-daily.php --now     don't wait for SEND_AT
//   php bin/send-daily.php --resend  send today's prompt again (implies --now)
//
// With TESTING=1 in .env, every run sends a prompt, whatever the time. The first
// one each day is official. The rest are extras, which aren't recorded anywhere.

/** @var Kjgcoop\DrawAndLog\App $app */
$app = require __DIR__ . '/../bootstrap.php';

$resend = in_array('--resend', $argv, true);
$testing = $app->config->testing;
$now = $resend || $testing || in_array('--now', $argv, true);

if (!$now && $app->now()->format('H:i') < $app->config->sendAt) {
    exit;
}

// Check before choosing a prompt, so that nothing is picked that can't be sent.
if (!$app->ntfy->isConfigured()) {
    fwrite(STDERR, "NTFY_TOPIC isn't set in .env, so there's nowhere to send the prompt.\n");
    exit(1);
}

// Stops a slow run overlapping with the next one and sending twice.
$lock = fopen($app->config->dataDir . '/send.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit;
}

$day = $app->days->getOrCreate($app->today());
if (!$day) {
    fwrite(STDERR, "There are no prompts to choose from. Add some at {$app->config->appUrl}/prompts.php\n");
    exit(1);
}
$alreadySent = $day['sent_at'] !== null;
if ($alreadySent && !$resend && !$testing) {
    if ($now) {
        echo "Today's prompt has already gone out. Use --resend to send it again.\n";
    }
    exit;
}

$extra = null;
if ($alreadySent && !$resend) {
    $extra = $app->prompts->pickExtra($day['prompt_id']);
    if (!$extra) {
        echo "There's no other prompt on the list to send as an extra.\n";
        exit;
    }
}

try {
    $app->ntfy->publish($extra ? $app->ntfy->extraMessage($extra) : $app->ntfy->promptMessage($day));
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

if (!$alreadySent) {
    $app->days->markSent($day);
}
$text = $extra ? $extra['text'] : $day['prompt_text'];
echo $extra ? 'Sent an extra, not logged: ' : 'Sent: ', $text !== '' ? $text : '(picture)', "\n";
