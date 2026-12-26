<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/**
 * Stores uploads as JPEGs outside the web root. Re-encoding shrinks phone
 * photos and strips their metadata, including where they were taken.
 */
final class Images
{
    public function __construct(
        private readonly string $dir,
        private readonly string $secret,
        private readonly int $maxSide,
        private readonly int $maxMegapixels,
        private readonly int $linkDays,
    ) {
    }

    /**
     * @param array<string, mixed> $upload an entry from $_FILES
     * @throws \InvalidArgumentException with a message fit to show the user
     */
    public function storeUpload(array $upload): string
    {
        $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new \InvalidArgumentException('That image is larger than the server allows.');
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            throw new \InvalidArgumentException('The image did not upload properly. Please try again.');
        }

        return $this->store($upload['tmp_name']);
    }

    /** Returns the stored file's name. */
    public function store(string $source): string
    {
        $size = @getimagesize($source);
        if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            throw new \InvalidArgumentException('Please use a JPEG, PNG, GIF or WebP image.');
        }
        [$width, $height, $type] = $size;
        $megapixels = $width * $height / 1_000_000;
        if ($megapixels > $this->maxMegapixels) {
            throw new \InvalidArgumentException(sprintf(
                'That image is %d megapixels, and the limit is %d. Shrink it, or raise IMAGE_MAX_MEGAPIXELS in .env.',
                ceil($megapixels),
                $this->maxMegapixels
            ));
        }

        $this->allowMemoryFor($width * $height, (int) filesize($source));
        $original = @imagecreatefromstring((string) file_get_contents($source));
        if (!$original) {
            throw new \InvalidArgumentException('That image could not be read.');
        }

        $scale = min(1, $this->maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $image = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled($image, $original, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        unset($original);
        $image = $this->applyOrientation($image, $source, $type);

        if (!is_dir($this->dir) && !mkdir($this->dir, 0770, true) && !is_dir($this->dir)) {
            throw new \RuntimeException("Can't create {$this->dir}.");
        }
        $name = bin2hex(random_bytes(16)) . '.jpg';
        if (!imagejpeg($image, $this->dir . '/' . $name, 85)) {
            throw new \RuntimeException("Can't write to {$this->dir}.");
        }

        return $name;
    }

    /** Full path to a stored image, or null if there's no such image. */
    public function path(string $name): ?string
    {
        // The pattern also stops names like ../../.env.
        if (!preg_match('/^[0-9a-f]{32}\.jpg$/D', $name)) {
            return null;
        }
        $path = $this->dir . '/' . $name;

        return is_file($path) ? $path : null;
    }

    public function delete(string $name): void
    {
        $path = $this->path($name);
        if ($path) {
            unlink($path);
        }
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

    /** Query string that lets ntfy fetch one image, without a login, for a few days. */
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

    /** An open image takes about four bytes per pixel, however small its file is. */
    private function allowMemoryFor(int $pixels, int $fileSize): void
    {
        $scaled = min($pixels, $this->maxSide ** 2);
        // The scaled copy is counted twice because turning it upright makes another.
        $needed = memory_get_usage() + 5 * ($pixels + 2 * $scaled) + 2 * $fileSize + 32 * 1024 * 1024;
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($limit !== -1 && $limit < $needed) {
            ini_set('memory_limit', (string) $needed);
        }
    }

    /** Phones often save photos sideways, with a tag saying which way is up. */
    private function applyOrientation(\GdImage $image, string $source, int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = (@exif_read_data($source) ?: [])['Orientation'] ?? 1;
        $degrees = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;

        return $degrees ? (imagerotate($image, $degrees, 0) ?: $image) : $image;
    }
}
