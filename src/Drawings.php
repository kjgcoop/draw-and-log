<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/** What you actually drew. */
final class Drawings
{
    public function __construct(private readonly Database $db)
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

    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 10): array
    {
        return $this->db->rows(
            'SELECT drawings.*, days.prompt_text, days.prompt_image
             FROM drawings LEFT JOIN days ON days.id = drawings.day_id
             ORDER BY drawn_on DESC, drawings.id DESC LIMIT ?',
            [$limit]
        );
    }
}
