<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/**
 * Stores pictures outside the web root. Each has a main file, and smaller
 * copies in folders beside it, all with the same name:
 *
 *   images/NAME.jpg            the main file, re-encoded as a JPEG
 *   images/screen/NAME.jpg     for looking at (left out if the main file is small enough)
 *   images/thumbs/NAME.jpg     for lists and the calendar (likewise)
 *   images/originals/NAME.*    drawings only: exactly what was uploaded
 *
 * Re-encoding strips the metadata, including where a photo was taken. Originals
 * still have theirs, so image.php only gives them to you when you're logged in.
 *
 * Missing copies are made the first time they're asked for.
 */
final class Images
{
    public const THUMB = 'thumb';
    public const SCREEN = 'screen';
    public const FULL = 'full';

    private const THUMB_SIDE = 400;
    private const FOLDERS = [self::THUMB => 'thumbs', self::SCREEN => 'screen'];
    private const EXTENSIONS = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

    public function __construct(
        private readonly string $dir,
        private readonly string $secret,
        private readonly int $keepSide,
        private readonly int $screenSide,
        private readonly int $maxMegapixels,
        private readonly int $linkDays,
    ) {
    }

    /**
     * Checks that an upload arrived, and returns where PHP put it.
     *
     * @param array<string, mixed> $upload an entry from $_FILES
     * @throws \InvalidArgumentException with a message fit to show the user
     */
    public static function uploadedFile(array $upload): string
    {
        $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new \InvalidArgumentException('That image is larger than the server allows.');
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            throw new \InvalidArgumentException('The image did not upload properly. Please try again.');
        }

        return $upload['tmp_name'];
    }

    /**
     * For prompts and references: keeps a copy of at most IMAGE_KEEP_SIDE.
     *
     * @return string the stored file's name
     * @throws \InvalidArgumentException with a message fit to show the user
     */
    public function store(string $source): string
    {
        $this->type($source);
        $megapixels = $this->megapixels($source);
        if ($megapixels > $this->maxMegapixels) {
            throw new \InvalidArgumentException(sprintf(
                'That image is %d megapixels, and the limit is %d. Shrink it, or raise IMAGE_MAX_MEGAPIXELS in .env.',
                ceil($megapixels),
                $this->maxMegapixels
            ));
        }

        $name = bin2hex(random_bytes(16)) . '.jpg';
        $this->makeAll($source, $name, $this->keepSide);

        return $name;
    }

    /**
     * For your drawings: keeps the exact file too, however big. If it has too
     * many megapixels to shrink, only the original is kept, and the smaller
     * copies are made once IMAGE_MAX_MEGAPIXELS has been raised.
     *
     * @return array{file: string, original: string}
     * @throws \InvalidArgumentException with a message fit to show the user
     */
    public function storeWithOriginal(string $source): array
    {
        $id = bin2hex(random_bytes(16));
        $original = $id . '.' . self::EXTENSIONS[$this->type($source)];

        if ($this->megapixels($source) <= $this->maxMegapixels) {
            $this->makeAll($source, "$id.jpg", $this->screenSide);
        }
        $this->write('originals/' . $original, static fn (string $path) => copy($source, $path));

        return ['file' => "$id.jpg", 'original' => $original];
    }

    /** Full path to a stored image, or null if there isn't one. */
    public function path(string $name, string $size = self::SCREEN): ?string
    {
        // The pattern also stops names like ../../.env.
        if (!preg_match('/^[0-9a-f]{32}\.jpg$/D', $name)) {
            return null;
        }
        $main = $this->dir . '/' . $name;
        if (!is_file($main) && !$this->rebuild($name)) {
            return null;
        }
        if (!isset(self::FOLDERS[$size])) {
            return $main;
        }

        $copy = $this->dir . '/' . self::FOLDERS[$size] . '/' . $name;
        $side = $size === self::THUMB ? self::THUMB_SIDE : $this->screenSide;
        if (is_file($copy)) {
            return $copy;
        }
        [$width, $height] = getimagesize($main) ?: [0, 0];
        if (max($width, $height) <= $side) {
            return $main;
        }
        $this->writeJpeg($this->scale($this->open($main), $side), self::FOLDERS[$size] . '/' . $name);

        return $copy;
    }

    /** Full path to exactly what was uploaded, or null if it wasn't kept. */
    public function originalPath(string $name): ?string
    {
        $path = $this->dir . '/originals/' . $name;

        return preg_match('/^[0-9a-f]{32}\.(jpg|png|gif|webp)$/D', $name) && is_file($path) ? $path : null;
    }

    /** Whether there's an original without any smaller copies, because it was too big to shrink. */
    public function isTooBigToShow(string $name): bool
    {
        return $this->path($name) === null && $this->originalFor($name) !== null;
    }

    /** The largest upload PHP will accept, in bytes. */
    public static function uploadLimit(): int
    {
        $limits = array_filter([
            ini_parse_quantity((string) ini_get('upload_max_filesize')),
            ini_parse_quantity((string) ini_get('post_max_size')),
        ]);

        return $limits ? min($limits) : PHP_INT_MAX;
    }

    /** Query string that lets ntfy fetch the screen-sized copy of one image, without a login, for a few days. */
    public function signedQuery(string $name): string
    {
        $expires = time() + $this->linkDays * 86400;

        return http_build_query(['f' => $name, 'e' => $expires, 's' => $this->sign($name, $expires)]);
    }

    public function isSigned(string $name, int $expires, string $signature): bool
    {
        return $expires >= time() && hash_equals($this->sign($name, $expires), $signature);
    }

    private function sign(string $name, int $expires): string
    {
        return hash_hmac('sha256', "image|$name|$expires", $this->secret);
    }

    private function type(string $source): int
    {
        $type = (@getimagesize($source) ?: [2 => 0])[2];
        if (!isset(self::EXTENSIONS[$type])) {
            throw new \InvalidArgumentException('Please use a JPEG, PNG, GIF or WebP image.');
        }

        return $type;
    }

    private function megapixels(string $source): float
    {
        [$width, $height] = getimagesize($source);

        return $width * $height / 1_000_000;
    }

    /** Makes the main file and the smaller copies, opening the source only once. */
    private function makeAll(string $source, string $name, int $mainSide): void
    {
        $main = $this->turnUpright($this->scale($this->open($source), $mainSide), $source);
        $this->writeJpeg($main, $name);

        foreach ([self::SCREEN => $this->screenSide, self::THUMB => self::THUMB_SIDE] as $size => $side) {
            if (max(imagesx($main), imagesy($main)) > $side) {
                $main = $this->scale($main, $side);
                $this->writeJpeg($main, self::FOLDERS[$size] . '/' . $name);
            }
        }
    }

    /** Makes the main file from the original, if there is one and the limit now allows it. */
    private function rebuild(string $name): bool
    {
        $original = $this->originalFor($name);
        if ($original === null || $this->megapixels($original) > $this->maxMegapixels) {
            return false;
        }
        try {
            $this->makeAll($original, $name, $this->screenSide);
        } catch (\InvalidArgumentException) {
            return false;
        }

        return true;
    }

    private function originalFor(string $name): ?string
    {
        foreach (self::EXTENSIONS as $extension) {
            $path = $this->originalPath(basename($name, '.jpg') . '.' . $extension);
            if ($path !== null) {
                return $path;
            }
        }

        return null;
    }

    private function open(string $source): \GdImage
    {
        [$width, $height, $type] = getimagesize($source);
        $this->allowMemoryFor($width * $height);
        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            IMAGETYPE_GIF => @imagecreatefromgif($source),
            IMAGETYPE_WEBP => @imagecreatefromwebp($source),
        };

        return $image ?: throw new \InvalidArgumentException('That image could not be read.');
    }

    /** A copy on a white background, with its longest side at most $side. */
    private function scale(\GdImage $original, int $side): \GdImage
    {
        $width = imagesx($original);
        $height = imagesy($original);
        $scale = min(1, $side / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $image = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled($image, $original, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $image;
    }

    private function writeJpeg(\GdImage $image, string $name): void
    {
        $this->write($name, static fn (string $path) => imagejpeg($image, $path, 85));
    }

    /**
     * Writes to a temporary file and then renames it, so that nobody is ever
     * given half a picture.
     *
     * @param callable(string): bool $save
     */
    private function write(string $name, callable $save): void
    {
        $path = $this->dir . '/' . $name;
        $folder = dirname($path);
        if (!is_dir($folder) && !@mkdir($folder, 0770, true) && !is_dir($folder)) {
            throw new \RuntimeException("Can't create $folder.");
        }
        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (!$save($temporary) || !rename($temporary, $path)) {
            @unlink($temporary);
            throw new \RuntimeException("Can't write to $folder.");
        }
    }

    /** An open image takes about four bytes per pixel, however small its file is. */
    private function allowMemoryFor(int $pixels): void
    {
        $scaled = min($pixels, max($this->keepSide, $this->screenSide) ** 2);
        // The scaled copy is counted twice because turning it upright makes another.
        $needed = memory_get_usage() + 5 * ($pixels + 2 * $scaled) + 32 * 1024 * 1024;
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($limit !== -1 && $limit < $needed) {
            ini_set('memory_limit', (string) $needed);
        }
    }

    /** Phones often save photos sideways, with a tag saying which way is up. */
    private function turnUpright(\GdImage $image, string $source): \GdImage
    {
        if (getimagesize($source)[2] !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = (@exif_read_data($source) ?: [])['Orientation'] ?? 1;
        $degrees = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;

        return $degrees ? (imagerotate($image, $degrees, 0) ?: $image) : $image;
    }
}
