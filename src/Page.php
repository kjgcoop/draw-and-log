<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/** The HTML shared by every page. */
final class Page
{
    public static function start(string $title, bool $nav = true): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Cache-Control: no-store');
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title><?= self::e($title) ?> - Draw and Log</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<?php if ($nav): ?>
<nav>
    <a href="index.php">Today</a>
    <a href="prompts.php">Prompts</a>
</nav>
<?php endif ?>
<main>
<h1><?= self::e($title) ?></h1>
        <?php
    }

    public static function end(): void
    {
        echo "</main>\n</body>\n</html>\n";
    }

    /** Escapes text for HTML. */
    public static function e(mixed $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** The words and/or picture of a prompt. */
    public static function prompt(string $text, ?string $image): void
    {
        echo '<div class="prompt">';
        if ($image !== null) {
            printf('<img src="image.php?f=%s" alt="%s">', self::e($image), self::e($text !== '' ? $text : 'Prompt picture'));
        }
        if ($text !== '') {
            printf('<p>%s</p>', self::e($text));
        }
        echo "</div>\n";
    }

    public static function formToken(Auth $auth): void
    {
        printf('<input type="hidden" name="form_token" value="%s">', self::e($auth->formToken()));
    }

    public static function niceDate(string $date): string
    {
        return (new \DateTimeImmutable($date))->format('l, F j');
    }
}
