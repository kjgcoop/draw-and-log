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
    ) {
    }

    public static function fromFile(string $file, string $defaultDataDir): self
    {
        if (!is_readable($file)) {
            throw new \RuntimeException("Can't read $file. Copy .env.example to .env and fill it in.");
        }

        return self::fromArray(\Dotenv\Dotenv::parse((string) file_get_contents($file)), $defaultDataDir);
    }

    /** @param array<string, string|null> $env */
    public static function fromArray(array $env, string $defaultDataDir): self
    {
        foreach (['APP_URL', 'SEND_AT', 'TIMEZONE', 'PASSWORD_HASH', 'NTFY_URL', 'NTFY_TOPIC'] as $key) {
            if (trim($env[$key] ?? '') === '') {
                throw new \RuntimeException("$key is missing from .env.");
            }
        }

        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $env['SEND_AT'])) {
            throw new \RuntimeException('SEND_AT must look like 09:00 (24-hour clock, with the leading zero).');
        }
        if (password_get_info($env['PASSWORD_HASH'])['algo'] === null) {
            throw new \RuntimeException('PASSWORD_HASH is not a valid hash. Run: php bin/hash-password.php');
        }
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $env['NTFY_TOPIC'])) {
            throw new \RuntimeException('NTFY_TOPIC may only use letters, digits, _ and -, up to 64 characters.');
        }

        return new self(
            rtrim($env['APP_URL'], '/'),
            $env['SEND_AT'],
            new \DateTimeZone($env['TIMEZONE']),
            $env['PASSWORD_HASH'],
            rtrim($env['NTFY_URL'], '/'),
            $env['NTFY_TOPIC'],
            $env['NTFY_TOKEN'] ?? '',
            rtrim(($env['DATA_DIR'] ?? '') ?: $defaultDataDir, '/'),
        );
    }
}
