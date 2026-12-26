<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/**
 * One user, one password, and a signed cookie that lasts. There's no session
 * to expire, so Firefox stays logged in. Changing the password logs everyone out.
 */
final class Auth
{
    private const COOKIE = 'draw_and_log';
    private const LIFETIME = 180 * 86400;
    private const MAX_FAILURES = 10;
    private const LOCKOUT = 15 * 60;

    public function __construct(private readonly Config $config, private readonly Database $db)
    {
    }

    public function isLoggedIn(): bool
    {
        [$expires, $signature] = explode('.', $this->cookie(), 2) + ['', ''];

        return ctype_digit($expires)
            && (int) $expires >= time()
            && hash_equals($this->sign("login|$expires"), $signature);
    }

    /** Sends visitors who aren't logged in to the login page, then back here. */
    public function requireLogin(): void
    {
        if (!$this->isLoggedIn()) {
            $query = $_SERVER['QUERY_STRING'] ?? '';
            $next = basename($_SERVER['SCRIPT_NAME']) . ($query !== '' ? "?$query" : '');
            header('Location: login.php?next=' . rawurlencode($next));
            exit;
        }
    }

    public function logIn(string $password): bool
    {
        if ($this->isLockedOut()) {
            return false;
        }
        if (!password_verify($password, $this->config->passwordHash)) {
            $this->db->transaction(function (): void {
                $this->db->setMeta('login_failures', $this->failures() + 1 . '|' . time());
            });

            return false;
        }

        $this->db->setMeta('login_failures', '0|0');
        $expires = (string) (time() + self::LIFETIME);
        $this->setCookie("$expires." . $this->sign("login|$expires"), (int) $expires);

        return true;
    }

    public function logOut(): void
    {
        $this->setCookie('', 1);
    }

    /** Ten wrong passwords in a row means a 15-minute wait. */
    public function isLockedOut(): bool
    {
        return $this->failures() >= self::MAX_FAILURES;
    }

    /** Goes in a hidden field of every form, to prove the form came from us. */
    public function formToken(): string
    {
        return $this->sign('form|' . $this->cookie());
    }

    public function requireFormToken(): void
    {
        $token = $_POST['form_token'] ?? '';
        if (!is_string($token) || !hash_equals($this->formToken(), $token)) {
            http_response_code(403);
            exit('This form has expired. Go back, reload the page and try again.');
        }
    }

    /** Only allows returning to one of our own pages. */
    public static function safeNext(mixed $next): string
    {
        return is_string($next) && preg_match('/^[a-z]+\.php(\?[\w=&%.-]*)?$/D', $next) ? $next : 'index.php';
    }

    private function failures(): int
    {
        [$count, $at] = explode('|', $this->db->meta('login_failures') ?? '0|0');

        return (int) $at > time() - self::LOCKOUT ? (int) $count : 0;
    }

    private function cookie(): string
    {
        $cookie = $_COOKIE[self::COOKIE] ?? '';

        return is_string($cookie) ? $cookie : '';
    }

    private function sign(string $what): string
    {
        return hash_hmac('sha256', $what . '|' . $this->config->passwordHash, $this->db->secret());
    }

    private function setCookie(string $value, int $expires): void
    {
        setcookie(self::COOKIE, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => str_starts_with($this->config->appUrl, 'https://'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
