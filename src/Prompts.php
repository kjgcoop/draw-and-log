<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/** The curated list, and the rules for choosing from it. */
final class Prompts
{
    public function __construct(private readonly Database $db)
    {
    }

    /** Adds one prompt per non-blank line, skipping any already on the list. Returns how many were added. */
    public function addLines(string $lines): int
    {
        return $this->db->transaction(function () use ($lines): int {
            $added = 0;
            foreach (preg_split('/\R/u', $lines) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $this->db->row('SELECT id FROM prompts WHERE text = ? AND image IS NULL', [$line])) {
                    continue;
                }
                $this->add($line, null);
                $added++;
            }

            return $added;
        });
    }

    public function add(string $text, ?string $image): int
    {
        $this->db->run(
            'INSERT INTO prompts (text, image, created_at) VALUES (?, ?, ?)',
            [trim($text), $image, Database::timestamp()]
        );

        return $this->db->lastId();
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->db->rows('SELECT * FROM prompts ORDER BY active DESC, id DESC');
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->row('SELECT * FROM prompts WHERE id = ?', [$id]);
    }

    /** Retired prompts are never picked, but stay in the history. */
    public function setActive(int $id, bool $active): void
    {
        $this->db->run('UPDATE prompts SET active = ?, sleep_until = NULL WHERE id = ?', [(int) $active, $id]);
    }

    /**
     * Chooses a prompt for $date:
     *
     * 1. A slept prompt that's due back always wins.
     * 2. Otherwise, a random one that hasn't been sent in this pass.
     * 3. Once everything has been sent, a new pass starts. The new pass won't
     *    open with the prompt that closed the last one.
     *
     * Nothing is marked as sent here; see markSent().
     *
     * @return array<string, mixed>|null null if there's nothing to choose from
     */
    public function pick(string $date): ?array
    {
        $slept = $this->db->row(
            'SELECT * FROM prompts WHERE active = 1 AND sleep_until <= ? ORDER BY sleep_until, id LIMIT 1',
            [$date]
        );
        if ($slept) {
            return $slept;
        }

        $fresh = 'SELECT * FROM prompts WHERE active = 1 AND sleep_until IS NULL AND shown_in_pass = 0';
        $pool = $this->db->rows($fresh);
        if (!$pool) {
            $this->db->run('UPDATE prompts SET shown_in_pass = 0');
            $pool = $this->db->rows($fresh);

            $last = $this->db->row('SELECT prompt_id FROM days WHERE sent_at IS NOT NULL ORDER BY date DESC LIMIT 1');
            if ($last && count($pool) > 1) {
                $pool = array_values(array_filter($pool, static fn ($p) => $p['id'] !== $last['prompt_id']));
            }
        }

        return $pool ? $pool[random_int(0, count($pool) - 1)] : null;
    }

    /**
     * Any active prompt other than $officialId, for sending while testing. It
     * isn't recorded anywhere, so it can still come up as a day's real prompt.
     *
     * @return array<string, mixed>|null null if there's nothing else on the list
     */
    public function pickExtra(int $officialId): ?array
    {
        return $this->db->row('SELECT * FROM prompts WHERE active = 1 AND id <> ? ORDER BY RANDOM() LIMIT 1', [$officialId]);
    }

    public function markSent(int $id): void
    {
        $this->db->run('UPDATE prompts SET shown_in_pass = 1, sleep_until = NULL WHERE id = ?', [$id]);
    }

    /** Takes a date rather than assuming tomorrow, so longer sleeps can be added later. */
    public function sleep(int $id, string $until): void
    {
        $this->db->run('UPDATE prompts SET sleep_until = ? WHERE id = ?', [$until, $id]);
    }

    public function wake(int $id): void
    {
        $this->db->run('UPDATE prompts SET sleep_until = NULL WHERE id = ?', [$id]);
    }
}
