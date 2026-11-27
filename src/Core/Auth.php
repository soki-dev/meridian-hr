<?php
declare(strict_types=1);

namespace Meridian\Core;

final class Auth
{
    private const MAX_ATTEMPTS = 8;      // pro IP und 15 Minuten
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function attempt(string $email, string $password): bool
    {
        $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? 'cli') . '|meridian');
        $since = gmdate('Y-m-d H:i:s', time() - 900);
        $count = (int)Db::value('SELECT COUNT(*) FROM hr_login_attempts WHERE ip_hash = ? AND created_at > ?', [$ipHash, $since]);
        if ($count >= self::MAX_ATTEMPTS) {
            return false;
        }
        $user = Db::one('SELECT * FROM hr_users WHERE email = ? AND active = 1', [mb_strtolower(trim($email))]);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            Db::insert('hr_login_attempts', ['ip_hash' => $ipHash, 'created_at' => now()]);
            return false;
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Db::update('hr_users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], ['id' => $user['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$user['id'];
        $_SESSION['locale'] = $user['locale'];
        Db::update('hr_users', ['last_login_at' => now()], ['id' => $user['id']]);
        self::$loaded = false;
        Audit::log('login', 'user', (int)$user['id'], [], $user);
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        self::$user = null;
        self::$loaded = true;
    }

    /** Aktuell angemeldeter Benutzer inkl. verknüpfter Personalakte (falls vorhanden). */
    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $uid = (int)($_SESSION['uid'] ?? 0);
            self::$user = $uid ? Db::one(
                'SELECT u.id, u.company_id, u.employee_id, u.email, u.role, u.locale,
                        e.first_name, e.last_name, e.location_id, e.department_id, e.manager_id
                   FROM hr_users u LEFT JOIN hr_employees e ON e.id = u.employee_id
                  WHERE u.id = ? AND u.active = 1', [$uid]) : null;
        }
        return self::$user;
    }

    /** Für Tests und Kommandozeile: Benutzer direkt setzen. */
    public static function actAs(?array $user): void
    {
        self::$user = $user;
        self::$loaded = true;
    }

    public static function displayName(?array $u = null): string
    {
        $u ??= self::user();
        if (!$u) {
            return '';
        }
        return trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: $u['email'];
    }
}
