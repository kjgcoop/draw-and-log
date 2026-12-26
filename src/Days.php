<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/** One row per daily prompt. */
final class Days
{
    public function __construct(private readonly Database $db, private readonly Prompts $prompts)
    {
    }

    /**
     * The row for $date, choosing a prompt if there isn't one yet. Calling it
     * again returns the same prompt, so a failed send can simply be retried.
     *
     * @return array<string, mixed>|null null if the prompt list is empty
     */
    public function getOrCreate(string $date): ?array
    {
        return $this->db->transaction(function () use ($date): ?array {
            $day = $this->db->row('SELECT * FROM days WHERE date = ?', [$date]);
            if ($day) {
                return $day;
            }

            $prompt = $this->prompts->pick($date);
            if (!$prompt) {
                return null;
            }

            $this->db->run(
                'INSERT INTO days (date, prompt_id, prompt_text, prompt_image, token, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$date, $prompt['id'], $prompt['text'], $prompt['image'], bin2hex(random_bytes(16)), Database::timestamp()]
            );

            return $this->find($this->db->lastId());
        });
    }

    /**
     * For testing: swaps $date's prompt for a newly picked one, so that it can
     * be sent again. Once you've logged a drawing of the day's prompt, it stays
     * put, because swapping it would change what the log says you drew.
     */
    public function repick(string $date): void
    {
        $this->db->transaction(function () use ($date): void {
            $day = $this->db->row('SELECT * FROM days WHERE date = ? AND sent_at IS NOT NULL', [$date]);
            if (!$day || $this->db->row('SELECT id FROM drawings WHERE day_id = ?', [$day['id']])) {
                return;
            }
            $prompt = $this->prompts->pick($date);
            if ($prompt) {
                $this->db->run(
                    'UPDATE days SET prompt_id = ?, prompt_text = ?, prompt_image = ?, token = ?,
                     slept_at = NULL, updated_at = ? WHERE id = ?',
                    [$prompt['id'], $prompt['text'], $prompt['image'], bin2hex(random_bytes(16)), Database::timestamp(), $day['id']]
                );
            }
        });
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->row('SELECT * FROM days WHERE id = ?', [$id]);
    }

    /** The prompt sent on a date. @return array<string, mixed>|null */
    public function onDate(string $date): ?array
    {
        return $this->db->row('SELECT * FROM days WHERE date = ? AND sent_at IS NOT NULL', [$date]);
    }

    /** The prompt you're currently working on: the last one actually sent. @return array<string, mixed>|null */
    public function current(): ?array
    {
        return $this->db->row('SELECT * FROM days WHERE sent_at IS NOT NULL ORDER BY date DESC LIMIT 1');
    }

    /** @param array<string, mixed> $day */
    public function markSent(array $day): void
    {
        $this->db->transaction(function () use ($day): void {
            $now = Database::timestamp();
            $this->db->run('UPDATE days SET sent_at = ?, updated_at = ? WHERE id = ?', [$now, $now, $day['id']]);
            $this->prompts->markSent($day['prompt_id']);
        });
    }

    /**
     * Brings the current prompt back the day after it was sent. Counting from
     * the prompt's own date means that tapping Sleep at 1 a.m. still gets you
     * the prompt at the next notification.
     *
     * @return bool false if the token is unknown or a newer prompt has gone out
     */
    public function sleep(string $token): bool
    {
        return $this->db->transaction(function () use ($token): bool {
            $day = $this->current();
            if (!$day || !hash_equals($day['token'], $token)) {
                return false;
            }

            $now = Database::timestamp();
            $this->db->run('UPDATE days SET slept_at = ?, updated_at = ? WHERE id = ?', [$now, $now, $day['id']]);
            $this->prompts->sleep(
                $day['prompt_id'],
                (new \DateTimeImmutable($day['date']))->modify('+1 day')->format('Y-m-d')
            );

            return true;
        });
    }
}
