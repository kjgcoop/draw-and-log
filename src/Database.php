<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

final class Database
{
    /** Each entry runs once, in order. Append to this list; never edit an entry that has shipped. */
    private const MIGRATIONS = [
        <<<'SQL'
        CREATE TABLE meta (name TEXT PRIMARY KEY, value TEXT NOT NULL);

        CREATE TABLE prompts (
            id            INTEGER PRIMARY KEY,
            text          TEXT NOT NULL DEFAULT '',
            image         TEXT,                          -- file name in data/images
            active        INTEGER NOT NULL DEFAULT 1,
            shown_in_pass INTEGER NOT NULL DEFAULT 0,    -- already sent in this trip through the list
            sleep_until   TEXT,                          -- date this prompt comes back
            created_at    TEXT NOT NULL,
            CHECK (text <> '' OR image IS NOT NULL)
        );

        -- One row per daily prompt. The prompt is copied in, so that editing
        -- the list later doesn't rewrite history.
        CREATE TABLE days (
            id           INTEGER PRIMARY KEY,
            date         TEXT NOT NULL UNIQUE,
            prompt_id    INTEGER NOT NULL REFERENCES prompts (id),
            prompt_text  TEXT NOT NULL,
            prompt_image TEXT,
            token        TEXT NOT NULL UNIQUE,           -- authorizes the Sleep button
            sent_at      TEXT,
            slept_at     TEXT,
            updated_at   TEXT NOT NULL
        );

        -- As many rows per date as you like. day_id is set when the drawing
        -- was of that day's prompt, and null when it was something else.
        CREATE TABLE drawings (
            id         INTEGER PRIMARY KEY,
            drawn_on   TEXT NOT NULL,
            day_id     INTEGER REFERENCES days (id),
            note       TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );
        CREATE INDEX drawings_drawn_on ON drawings (drawn_on);
        SQL,
        <<<'SQL'
        ALTER TABLE drawings ADD COLUMN image TEXT;      -- file name in data/images
        SQL,
        <<<'SQL'
        -- A drawing can have any number of pictures. Nothing is ever deleted,
        -- only hidden.
        ALTER TABLE drawings ADD COLUMN hidden_at TEXT;
        CREATE TABLE drawing_images (
            id         INTEGER PRIMARY KEY,
            drawing_id INTEGER NOT NULL REFERENCES drawings (id),
            file       TEXT NOT NULL,                    -- file name in data/images
            original   TEXT,                             -- file name in data/images/originals, if it was kept
            sha256     TEXT,                             -- of the upload, to spot the same file twice
            note       TEXT NOT NULL DEFAULT '',
            hidden_at  TEXT,
            created_at TEXT NOT NULL
        );
        CREATE INDEX drawing_images_drawing_id ON drawing_images (drawing_id);
        INSERT INTO drawing_images (drawing_id, file, created_at)
            SELECT id, image, created_at FROM drawings WHERE image IS NOT NULL ORDER BY id;
        ALTER TABLE drawings DROP COLUMN image;
        SQL,
        <<<'SQL'
        ALTER TABLE prompts ADD COLUMN sha256 TEXT;      -- of the uploaded picture, to spot the same file twice
        SQL,
        <<<'SQL'
        -- The picture chosen to stand for a day on the calendar. Days without
        -- a row here use their first one. The date is the key, so a day can't
        -- have two.
        CREATE TABLE covers (
            date             TEXT PRIMARY KEY,
            drawing_image_id INTEGER NOT NULL REFERENCES drawing_images (id)
        );
        SQL,
        <<<'SQL'
        -- Pictures you worked from. Each is stored once, however many drawings
        -- use it.
        CREATE TABLE reference_images (
            id         INTEGER PRIMARY KEY,
            file       TEXT NOT NULL,                    -- file name in data/images
            sha256     TEXT NOT NULL UNIQUE,             -- of the upload, to spot the same file twice
            hidden_at  TEXT,
            created_at TEXT NOT NULL
        );
        CREATE TABLE drawing_references (
            drawing_id         INTEGER NOT NULL REFERENCES drawings (id),
            reference_image_id INTEGER NOT NULL REFERENCES reference_images (id),
            PRIMARY KEY (drawing_id, reference_image_id)
        ) WITHOUT ROWID;
        CREATE INDEX drawing_references_image ON drawing_references (reference_image_id);
        SQL,
    ];

    private readonly \PDO $pdo;

    public function __construct(string $file)
    {
        // SQLite also writes temporary files next to the database, so the
        // folder has to be writable, not only the file.
        if (!is_writable(dirname($file)) || (file_exists($file) && !is_writable($file))) {
            throw new SetupException("Can't write to the data folder. This script or web server's user needs write access to it and everything in it.");
        }

        $this->pdo = new \PDO('sqlite:' . $file, options: [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON;');
        $this->migrate();
    }

    /** @param list<mixed> $params */
    public function run(string $sql, array $params = []): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement;
    }

    /**
     * @param list<mixed> $params
     * @return array<string, mixed>|null
     */
    public function row(string $sql, array $params = []): ?array
    {
        return $this->run($sql, $params)->fetch() ?: null;
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    public function rows(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    public function lastId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        // IMMEDIATE takes the write lock up front, so two requests can't both
        // read the old state and then both write.
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $work();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    public function meta(string $name): ?string
    {
        return $this->row('SELECT value FROM meta WHERE name = ?', [$name])['value'] ?? null;
    }

    public function setMeta(string $name, string $value): void
    {
        $this->run('INSERT INTO meta (name, value) VALUES (?, ?)
            ON CONFLICT (name) DO UPDATE SET value = excluded.value', [$name, $value]);
    }

    /** Random key for signing cookies and image links. Created with the database. */
    public function secret(): string
    {
        return (string) $this->meta('secret');
    }

    /** UTC, for the *_at columns. */
    public static function timestamp(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }

    private function version(): int
    {
        return (int) $this->pdo->query('PRAGMA user_version')->fetchColumn();
    }

    private function migrate(): void
    {
        if ($this->version() >= count(self::MIGRATIONS)) {
            return;
        }

        $this->transaction(function (): void {
            // Read the version again now that we hold the lock.
            foreach (array_slice(self::MIGRATIONS, $this->version(), null, true) as $index => $sql) {
                $this->pdo->exec($sql);
                $this->pdo->exec('PRAGMA user_version = ' . ($index + 1));
            }
            if ($this->meta('secret') === null) {
                $this->setMeta('secret', bin2hex(random_bytes(32)));
            }
        });
    }
}
