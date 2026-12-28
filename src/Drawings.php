<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/** What you actually drew. Entries and pictures can be hidden, but never deleted. */
final class Drawings
{
    /** "image" is the first picture that isn't hidden, for lists. */
    private const SELECT = 'SELECT drawings.*, days.prompt_text, days.prompt_image,
            (SELECT file FROM drawing_images WHERE drawing_id = drawings.id AND hidden_at IS NULL ORDER BY id LIMIT 1) AS image
        FROM drawings LEFT JOIN days ON days.id = drawings.day_id';

    public function __construct(private readonly Database $db, private readonly Images $images)
    {
    }

    /** @param int|null $dayId the day whose prompt this is a drawing of, or null for something else */
    public function add(string $drawnOn, ?int $dayId, string $note): int
    {
        return $this->db->transaction(function () use ($drawnOn, $dayId, $note): int {
            $now = Database::timestamp();
            $this->db->run(
                'INSERT INTO drawings (drawn_on, day_id, note, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
                [$drawnOn, $dayId, trim($note), $now, $now]
            );
            $id = $this->db->lastId();

            if ($dayId !== null) {
                // You drew it after all, so there's no need to bring it back.
                $this->db->run(
                    'UPDATE prompts SET sleep_until = NULL WHERE id = (SELECT prompt_id FROM days WHERE id = ?)',
                    [$dayId]
                );
            }

            return $id;
        });
    }

    public function update(int $id, string $drawnOn, string $note): void
    {
        $this->db->run(
            'UPDATE drawings SET drawn_on = ?, note = ?, updated_at = ? WHERE id = ?',
            [$drawnOn, trim($note), Database::timestamp(), $id]
        );
    }

    public function setHidden(int $id, bool $hidden): void
    {
        $now = Database::timestamp();
        $this->db->run('UPDATE drawings SET hidden_at = ?, updated_at = ? WHERE id = ?', [$hidden ? $now : null, $now, $id]);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->row(self::SELECT . ' WHERE drawings.id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 10): array
    {
        return $this->db->rows(
            self::SELECT . ' WHERE drawings.hidden_at IS NULL ORDER BY drawn_on DESC, drawings.id DESC LIMIT ?',
            [$limit]
        );
    }

    /** Everything on a date, hidden or not. @return list<array<string, mixed>> */
    public function onDate(string $date): array
    {
        return $this->db->rows(self::SELECT . ' WHERE drawn_on = ? ORDER BY drawings.id', [$date]);
    }

    /**
     * Adds a picture, keeping the exact file. If this drawing already has the
     * same file, it isn't stored again, but it's shown again if it was hidden,
     * and takes the new note if there is one.
     *
     * @param string $source path to the uploaded file
     * @return bool false if this drawing already had it
     * @throws \InvalidArgumentException with a message fit to show the user
     */
    public function addImage(int $drawingId, string $source, string $note = ''): bool
    {
        $note = trim($note);
        $hash = (string) hash_file('sha256', $source);
        $same = $this->db->row('SELECT id FROM drawing_images WHERE drawing_id = ? AND sha256 = ?', [$drawingId, $hash]);
        if ($same) {
            $this->db->run(
                "UPDATE drawing_images SET hidden_at = NULL, note = COALESCE(NULLIF(?, ''), note) WHERE id = ?",
                [$note, $same['id']]
            );
            $this->touch($drawingId);

            return false;
        }

        $stored = $this->images->storeWithOriginal($source);
        $this->db->run(
            'INSERT INTO drawing_images (drawing_id, file, original, sha256, note, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$drawingId, $stored['file'], $stored['original'], $hash, $note, Database::timestamp()]
        );
        $this->touch($drawingId);

        return true;
    }

    /** All of a drawing's pictures, hidden or not. @return list<array<string, mixed>> */
    public function images(int $drawingId): array
    {
        return $this->db->rows('SELECT * FROM drawing_images WHERE drawing_id = ? ORDER BY id', [$drawingId]);
    }

    /** Asks for the drawing too, so that a form can only change its own drawing's pictures. */
    public function updateImage(int $drawingId, int $imageId, string $note, bool $hidden): void
    {
        $this->db->run(
            'UPDATE drawing_images SET note = ?, hidden_at = CASE WHEN ? THEN COALESCE(hidden_at, ?) END
             WHERE id = ? AND drawing_id = ?',
            [trim($note), (int) $hidden, Database::timestamp(), $imageId, $drawingId]
        );
    }

    /**
     * How many drawings of each kind were made on each day of a month. Days
     * without any are left out.
     *
     * @param string $month like 2026-12
     * @return array<string, array{prompt: int, other: int}>
     */
    public function countsFor(string $month): array
    {
        $counts = [];
        $rows = $this->db->rows(
            'SELECT drawn_on, COUNT(day_id) AS prompt, COUNT(*) - COUNT(day_id) AS other
             FROM drawings WHERE hidden_at IS NULL AND drawn_on BETWEEN ? AND ? GROUP BY drawn_on',
            ["$month-01", "$month-31"]
        );
        foreach ($rows as $row) {
            $counts[$row['drawn_on']] = ['prompt' => $row['prompt'], 'other' => $row['other']];
        }

        return $counts;
    }

    /**
     * The picture that stands for each day of a month: the one you chose, or
     * else the first. A chosen picture that has since been hidden, or moved to
     * another date, doesn't count.
     *
     * @param string $month like 2026-12
     * @return array<string, array<string, mixed>> rows from drawing_images, by date
     */
    public function coversFor(string $month): array
    {
        $covers = [];
        $rows = $this->db->rows(
            'SELECT drawings.drawn_on, drawing_images.*
             FROM drawing_images
             JOIN drawings ON drawings.id = drawing_images.drawing_id
             LEFT JOIN covers ON covers.date = drawings.drawn_on AND covers.drawing_image_id = drawing_images.id
             WHERE drawings.hidden_at IS NULL AND drawing_images.hidden_at IS NULL AND drawn_on BETWEEN ? AND ?
             ORDER BY drawn_on, covers.date IS NULL, drawing_images.id',
            ["$month-01", "$month-31"]
        );
        foreach ($rows as $row) {
            $covers[$row['drawn_on']] ??= $row;
        }

        return $covers;
    }

    /** Does nothing if the picture isn't from that date. */
    public function setCover(string $date, int $imageId): void
    {
        $this->db->run(
            'INSERT OR REPLACE INTO covers (date, drawing_image_id)
             SELECT drawn_on, drawing_images.id
             FROM drawing_images JOIN drawings ON drawings.id = drawing_images.drawing_id
             WHERE drawn_on = ? AND drawing_images.id = ?',
            [$date, $imageId]
        );
    }

    private function touch(int $id): void
    {
        $this->db->run('UPDATE drawings SET updated_at = ? WHERE id = ?', [Database::timestamp(), $id]);
    }
}
