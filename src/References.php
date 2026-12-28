<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/** Pictures you worked from. Each is stored once, and any number of drawings can use it. */
final class References
{
    /** "uses" leaves out hidden drawings. "added_on" is for display. */
    private const SELECT = 'SELECT reference_images.*, substr(reference_images.created_at, 1, 10) AS added_on,
            (SELECT COUNT(*) FROM drawing_references JOIN drawings ON drawings.id = drawing_id
             WHERE reference_image_id = reference_images.id AND drawings.hidden_at IS NULL) AS uses
        FROM reference_images';

    public function __construct(private readonly Database $db, private readonly Images $images)
    {
    }

    /**
     * Uploads a reference for a drawing. A file that's already here is used
     * again rather than stored twice, and shown again if it was hidden.
     *
     * @param string $source path to the uploaded file
     * @return bool false if the file was already here
     * @throws \InvalidArgumentException with a message fit to show the user
     */
    public function addTo(int $drawingId, string $source): bool
    {
        $hash = (string) hash_file('sha256', $source);
        $same = $this->db->row('SELECT id FROM reference_images WHERE sha256 = ?', [$hash]);
        if ($same) {
            $id = $same['id'];
            $this->setHidden($id, false);
        } else {
            $this->db->run(
                'INSERT INTO reference_images (file, sha256, created_at) VALUES (?, ?, ?)',
                [$this->images->store($source), $hash, Database::timestamp()]
            );
            $id = $this->db->lastId();
        }
        $this->link($drawingId, $id);
        $this->db->run('UPDATE drawings SET updated_at = ? WHERE id = ?', [Database::timestamp(), $drawingId]);

        return !$same;
    }

    /**
     * Makes these the drawing's references. Any others are unlinked, but stay
     * in the gallery.
     *
     * @param list<int> $ids
     */
    public function choose(int $drawingId, array $ids): void
    {
        $this->db->transaction(function () use ($drawingId, $ids): void {
            $this->db->run('DELETE FROM drawing_references WHERE drawing_id = ?', [$drawingId]);
            foreach ($ids as $id) {
                $this->link($drawingId, $id);
            }
        });
    }

    /** A drawing's references. @return list<array<string, mixed>> */
    public function of(int $drawingId): array
    {
        return $this->db->rows(
            self::SELECT . ' JOIN drawing_references ON reference_image_id = reference_images.id
             WHERE drawing_id = ? ORDER BY reference_images.id',
            [$drawingId]
        );
    }

    /** Newest first, hidden or not. @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->db->rows(self::SELECT . ' ORDER BY reference_images.id DESC');
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->row(self::SELECT . ' WHERE reference_images.id = ?', [$id]);
    }

    /** The drawings that used a reference, newest first. @return list<array<string, mixed>> */
    public function usedIn(int $id): array
    {
        return $this->db->rows(
            'SELECT drawings.*,
                (SELECT file FROM drawing_images WHERE drawing_id = drawings.id AND hidden_at IS NULL ORDER BY id LIMIT 1) AS image
             FROM drawings JOIN drawing_references ON drawing_id = drawings.id
             WHERE reference_image_id = ? AND drawings.hidden_at IS NULL ORDER BY drawn_on DESC, drawings.id DESC',
            [$id]
        );
    }

    /** Hidden ones leave the gallery, but stay on the drawings that used them. */
    public function setHidden(int $id, bool $hidden): void
    {
        $this->db->run('UPDATE reference_images SET hidden_at = ? WHERE id = ?', [$hidden ? Database::timestamp() : null, $id]);
    }

    /** Ignores references that don't exist, and ones that are already linked. */
    private function link(int $drawingId, int $id): void
    {
        $this->db->run(
            'INSERT OR IGNORE INTO drawing_references (drawing_id, reference_image_id)
             SELECT ?, id FROM reference_images WHERE id = ?',
            [$drawingId, $id]
        );
    }
}
