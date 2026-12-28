<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

final class Config
{
    public function __construct(
        public readonly string $appUrl,
        public readonly string $sendAt,
        public readonly \DateTimeZone $timezone,
        public readonly string $passwordHash,
        public readonly string $ntfyUrl,
        public readonly string $ntfyTopic,
        public readonly string $ntfyToken,
        public readonly string $dataDir,
        public readonly bool $testing,
        public readonly int $imageKeepSide,
        public readonly int $imageMaxSide,
        public readonly int $imageMaxMegapixels,
        public readonly int $imageLinkDays,
    ) {
    }

    /** Reads .env if there is one. In Docker there isn't: the settings are environment variables. */
    public static function load(string $file, string $defaultDataDir): self
    {
        return !file_exists($file) && getenv('APP_URL') !== false
            ? self::fromArray(getenv(), $defaultDataDir)
            : self::fromFile($file, $defaultDataDir);
    }

    public static function fromFile(string $file, string $defaultDataDir): self
    {
        if (!is_readable($file)) {
            throw new SetupException("Can't read .env. Copy .env.example to .env, fill it in, and make sure the web server's user can read it.");
        }

        try {
            $env = \Dotenv\Dotenv::parse((string) file_get_contents($file));
        } catch (\Dotenv\Exception\InvalidFileException) {
            // The library's own message can quote the file, so don't repeat it.
            throw new SetupException('.env has a syntax error. Check for unmatched quotes.');
        }

        return self::fromArray($env, $defaultDataDir);
    }

    /** @param array<string, string|null> $env */
    public static function fromArray(array $env, string $defaultDataDir): self
    {
        foreach (['APP_URL', 'SEND_AT', 'TIMEZONE', 'PASSWORD_HASH', 'NTFY_URL'] as $key) {
            if (trim($env[$key] ?? '') === '') {
                throw new SetupException("$key is missing from .env. See .env.example for what it does.");
            }
        }

        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $env['SEND_AT'])) {
            throw new SetupException('SEND_AT must look like 09:00 (24-hour clock, with the leading zero).');
        }
        if (password_get_info($env['PASSWORD_HASH'])['algo'] === null) {
            throw new SetupException('PASSWORD_HASH is not a valid hash. Run: php bin/hash-password.php');
        }
        if (!in_array($env['TIMEZONE'], \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            throw new SetupException('TIMEZONE must be a name like America/Los_Angeles.');
        }

        // Optional, so that you can look around before setting up ntfy.
        $topic = trim($env['NTFY_TOPIC'] ?? '');
        if ($topic !== '' && !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $topic)) {
            throw new SetupException('NTFY_TOPIC may only use letters, digits, _ and -, up to 64 characters.');
        }

        $testing = trim($env['TESTING'] ?? '');
        if (!in_array($testing, ['', '0', '1'], true)) {
            throw new SetupException('TESTING must be 0 or 1.');
        }

        return new self(
            rtrim($env['APP_URL'], '/'),
            $env['SEND_AT'],
            new \DateTimeZone($env['TIMEZONE']),
            $env['PASSWORD_HASH'],
            rtrim($env['NTFY_URL'], '/'),
            $topic,
            $env['NTFY_TOKEN'] ?? '',
            rtrim(($env['DATA_DIR'] ?? '') ?: $defaultDataDir, '/'),
            $testing === '1',
            self::positiveInt($env, 'IMAGE_KEEP_SIDE', 3840),
            self::positiveInt($env, 'IMAGE_MAX_SIDE', 1600),
            self::positiveInt($env, 'IMAGE_MAX_MEGAPIXELS', 60),
            self::positiveInt($env, 'IMAGE_LINK_DAYS', 2),
        );
    }

    /** @param array<string, string|null> $env */
    private static function positiveInt(array $env, string $key, int $default): int
    {
        $value = trim($env[$key] ?? '');
        if ($value === '') {
            return $default;
        }
        if (!preg_match('/^[1-9]\d{0,5}$/D', $value)) {
            throw new SetupException("$key must be a whole number above 0, without commas or units.");
        }

        return (int) $value;
    }
}
