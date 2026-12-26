<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/** What you actually drew. */
final class Drawings
{
    private const SELECT = 'SELECT drawings.*, days.prompt_text, days.prompt_image
        FROM drawings LEFT JOIN days ON days.id = drawings.day_id';

    public function __construct(private readonly Database $db, private readonly Images $images)
    {
    }

    /**
     * @param int|null $dayId the day whose prompt this is a drawing of, or null for something else
     * @param string|null $image a name from Images::store()
     */
    public function add(string $drawnOn, ?int $dayId, string $note, ?string $image = null): int
    {
        return $this->db->transaction(function () use ($drawnOn, $dayId, $note, $image): int {
            $now = Database::timestamp();
            $this->db->run(
                'INSERT INTO drawings (drawn_on, day_id, note, image, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$drawnOn, $dayId, trim($note), $image, $now, $now]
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

    /** @param string|null $image the photo it should have from now on; any other is deleted */
    public function update(int $id, string $drawnOn, string $note, ?string $image): void
    {
        $old = $this->find($id);
        $this->db->run(
            'UPDATE drawings SET drawn_on = ?, note = ?, image = ?, updated_at = ? WHERE id = ?',
            [$drawnOn, trim($note), $image, Database::timestamp(), $id]
        );
        if ($old && $old['image'] !== null && $old['image'] !== $image) {
            $this->images->delete($old['image']);
        }
    }

    public function delete(int $id): void
    {
        $old = $this->find($id);
        $this->db->run('DELETE FROM drawings WHERE id = ?', [$id]);
        if ($old && $old['image'] !== null) {
            $this->images->delete($old['image']);
        }
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->row(self::SELECT . ' WHERE drawings.id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 10): array
    {
        return $this->db->rows(self::SELECT . ' ORDER BY drawn_on DESC, drawings.id DESC LIMIT ?', [$limit]);
    }

    /** @return list<array<string, mixed>> */
    public function onDate(string $date): array
    {
        return $this->db->rows(self::SELECT . ' WHERE drawn_on = ? ORDER BY drawings.id', [$date]);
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
             FROM drawings WHERE drawn_on BETWEEN ? AND ? GROUP BY drawn_on',
            ["$month-01", "$month-31"]
        );
        foreach ($rows as $row) {
            $counts[$row['drawn_on']] = ['prompt' => $row['prompt'], 'other' => $row['other']];
        }

        return $counts;
    }
}
