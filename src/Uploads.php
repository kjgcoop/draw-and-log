<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/** Handles file fields that take several pictures, such as <input type="file" name="photos[]" multiple>. */
final class Uploads
{
    /**
     * Gives each chosen file to $add. A file that's refused doesn't stop the others.
     *
     * @param callable(string): bool $add takes a path, returns false if it already had that file,
     *                                    throws InvalidArgumentException to refuse it
     * @return array{added: int, skipped: int, errors: list<array{name: string, message: string}>}
     */
    public static function each(string $field, callable $add): array
    {
        $result = ['added' => 0, 'skipped' => 0, 'errors' => []];
        foreach (self::files($field) as $file) {
            try {
                $add(Images::uploadedFile($file)) ? $result['added']++ : $result['skipped']++;
            } catch (\InvalidArgumentException $e) {
                $result['errors'][] = ['name' => (string) $file['name'], 'message' => $e->getMessage()];
            }
        }

        return $result;
    }

    /**
     * PHP groups a multiple field by property (all the names, then all the
     * paths, and so on). This turns it into one entry per file.
     *
     * @return list<array<string, mixed>>
     */
    private static function files(string $field): array
    {
        $files = [];
        foreach ((array) ($_FILES[$field]['error'] ?? []) as $index => $error) {
            // A field that's left empty still arrives, as one file with this error.
            if ($error !== UPLOAD_ERR_NO_FILE) {
                $files[] = array_map(static fn ($values) => ((array) $values)[$index] ?? null, $_FILES[$field]);
            }
        }

        return $files;
    }
}
