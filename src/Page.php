<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/** The HTML shared by every page. */
final class Page
{
    public static function start(string $title, bool $nav = true): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' blob:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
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
    <link rel="stylesheet" href="<?= self::asset('style.css') ?>">
    <script src="<?= self::asset('app.js') ?>" defer></script>
</head>
<body>
<?php if ($nav): ?>
<nav>
    <a href="index.php">Today</a>
    <a href="calendar.php">Calendar</a>
    <a href="prompts.php">Prompts</a>
    <a href="references.php">References</a>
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

    /** The address changes whenever the file does, so browsers never use an old copy after an update. */
    private static function asset(string $file): string
    {
        return $file . '?v=' . filemtime(__DIR__ . '/../public/' . $file);
    }

    /** Escapes text for HTML. */
    public static function e(mixed $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Address of a stored image. */
    public static function imageUrl(string $name, string $size = Images::SCREEN): string
    {
        return 'image.php?' . http_build_query(['f' => $name, 'size' => $size]);
    }

    /**
     * A picture that opens larger when tapped: in a pop-up, or as a page of its
     * own if app.js didn't load.
     *
     * @param string $size the copy to show in the page
     * @param string|null $original the exact upload, if it was kept
     */
    public static function picture(string $name, string $alt, string $size = Images::THUMB, ?string $original = null): void
    {
        printf(
            '<a class="zoom" href="%s" data-full="%s"><img src="%s" alt="%s" loading="lazy"></a>',
            self::e(self::imageUrl($name)),
            self::e($original !== null ? self::imageUrl($original, 'original') : self::imageUrl($name, Images::FULL)),
            self::e(self::imageUrl($name, $size)),
            self::e($alt)
        );
    }

    /** The words and/or picture of a prompt. */
    public static function prompt(string $text, ?string $image): void
    {
        echo '<div class="prompt">';
        if ($image !== null) {
            self::picture($image, $text !== '' ? $text : 'Prompt picture', Images::SCREEN);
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

    /**
     * One logged drawing, as shown on its day. If it was of a prompt, that goes
     * beside the first picture.
     *
     * @param array<string, mixed> $drawing
     * @param list<array<string, mixed>> $images its pictures, without the hidden ones
     */
    public static function drawing(array $drawing, array $images): void
    {
        $fromPrompt = $drawing['day_id'] !== null;
        $first = array_shift($images);
        echo '<div class="', $fromPrompt ? 'pair' : 'single', "\">\n";
        if ($fromPrompt) {
            echo '<div><h3 class="from-prompt">The prompt</h3>';
            self::prompt($drawing['prompt_text'], $drawing['prompt_image']);
            echo "</div>\n";
        }
        printf('<div class="photo"><h3 class="%s">%s</h3>', $fromPrompt ? 'from-prompt' : 'other', $fromPrompt ? 'What I drew' : 'Something else');
        if ($first) {
            self::picture($first['file'], self::alt($first), Images::SCREEN, $first['original']);
        } else {
            echo '<p class="no-photo quiet">No photo</p>';
        }
        echo "</div>\n</div>\n";
        if ($images) {
            echo '<div class="tiles">';
            foreach ($images as $image) {
                self::picture($image['file'], self::alt($image), Images::THUMB, $image['original']);
            }
            echo "</div>\n";
        }
        self::note($drawing['note']);
    }

    /** @param array<string, mixed> $image a drawing's picture */
    public static function alt(array $image): string
    {
        return $image['note'] !== '' ? $image['note'] : 'My drawing';
    }

    public static function note(string $note): void
    {
        if ($note !== '') {
            printf("<p>%s</p>\n", nl2br(self::e($note)));
        }
    }

    /**
     * Attributes for a form with file fields, so that app.js sends the pictures
     * one at a time. Each file field needs a data-kind that upload.php knows.
     */
    public static function uploadForm(): string
    {
        return sprintf('method="post" enctype="multipart/form-data" data-upload data-limit="%d"', Images::uploadLimit());
    }

    public static function notFound(string $message): never
    {
        http_response_code(404);
        self::start('Not found');
        echo '<p>', self::e($message), "</p>\n";
        self::end();
        exit;
    }

    public static function uploadHint(): string
    {
        $limit = Images::uploadLimit();

        return $limit === PHP_INT_MAX ? '' : sprintf('Up to %s MB each.', round($limit / 1048576, 1));
    }

    /** Returns $date if it's a real YYYY-MM-DD date, otherwise null. */
    public static function validDate(mixed $date): ?string
    {
        $parsed = is_string($date) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;

        return $parsed && $parsed->format('Y-m-d') === $date ? $date : null;
    }

    public static function niceDate(string $date): string
    {
        return (new \DateTimeImmutable($date))->format('l, F j');
    }
}
