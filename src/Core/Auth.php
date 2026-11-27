<?php
declare(strict_types=1);

namespace Meridian\Core;

final class Auth
{
    private const MAX_ATTEMPTS = 8;      // pro IP und 15 Minuten
    private static ?array $user = null;
    private static bool $loaded = false;

    /** @return bool|string true = angemeldet, '2fa' = zweiter Faktor nötig, false = abgelehnt */
    public static function attempt(string $email, string $password): bool|string
    {
        $user = self::checkPassword($email, $password);
        if (!$user) {
            return false;
        }
        if ((int)($user['totp_enabled'] ?? 0) === 1) {
            self::regenerate();
            $_SESSION['pending_2fa'] = ['uid' => (int)$user['id'], 'at' => time()];
            return '2fa';
        }
        self::complete($user);
        return true;
    }

    /** Zweiten Faktor prüfen (Code aus der App oder Wiederherstellungscode). */
    public static function attemptSecondFactor(string $code): bool
    {
        $p = $_SESSION['pending_2fa'] ?? null;
        if (!$p || time() - $p['at'] > 300) {
            unset($_SESSION['pending_2fa']);
            return false;
        }
        $user = Db::one('SELECT * FROM hr_users WHERE id = ? AND active = 1', [$p['uid']]);
        if (!$user || !self::checkSecondFactor($user, $code)) {
            return false;
        }
        unset($_SESSION['pending_2fa']);
        self::complete($user);
        return true;
    }

    /** Zu viele Fehlversuche von dieser IP in den letzten 15 Minuten? */
    public static function throttled(): bool
    {
        return (int)Db::value('SELECT COUNT(*) FROM hr_login_attempts WHERE ip_hash = ? AND created_at > ?',
            [self::ipHash(), gmdate('Y-m-d H:i:s', time() - 900)]) >= self::MAX_ATTEMPTS;
    }

    private static function ipHash(): string
    {
        return hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? 'cli') . '|meridian');
    }

    private static function failed(): void
    {
        Db::insert('hr_login_attempts', ['ip_hash' => self::ipHash(), 'created_at' => now()]);
    }

    /** E-Mail + Passwort prüfen (Web und App). @return array|null Benutzerzeile */
    public static function checkPassword(string $email, string $password): ?array
    {
        if (self::throttled()) {
            return null;
        }
        $user = Db::one('SELECT * FROM hr_users WHERE email = ? AND active = 1', [mb_strtolower(trim($email))]);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            self::failed();
            return null;
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Db::update('hr_users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], ['id' => $user['id']]);
        }
        return $user;
    }

    /** Code aus der Authenticator-App oder Wiederherstellungscode prüfen (Web und App). */
    public static function checkSecondFactor(array $user, string $code): bool
    {
        if (self::throttled()) {
            return false;
        }
        $ok = false;
        if ($user['totp_secret']) {
            $step = Totp::verify((string)Crypto::decrypt($user['totp_secret']), $code);
            if ($step !== null && !Db::value('SELECT rkey FROM hr_reminders_sent WHERE rkey = ?', ["totp:{$user['id']}:$step"])) {
                Db::insert('hr_reminders_sent', ['rkey' => "totp:{$user['id']}:$step", 'created_at' => now()]); // kein zweites Mal derselbe Code
                $ok = true;
            }
            if (!$ok && $user['recovery_codes']) {
                $codes = json_decode($user['recovery_codes'], true) ?: [];
                foreach ($codes as $i => $hash) {
                    if (password_verify(strtolower(trim($code)), $hash)) {
                        unset($codes[$i]);
                        Db::update('hr_users', ['recovery_codes' => json_encode(array_values($codes))], ['id' => $user['id']]);
                        Audit::log('2fa.recovery_used', 'user', (int)$user['id'], ['left' => count($codes)], $user);
                        $ok = true;
                        break;
                    }
                }
            }
        }
        if (!$ok) {
            self::failed();
        }
        return $ok;
    }

    private static function complete(array $user): void
    {
        self::regenerate();
        $_SESSION['uid'] = (int)$user['id'];
        $_SESSION['locale'] = $user['locale'];
        Db::update('hr_users', ['last_login_at' => now()], ['id' => $user['id']]);
        self::$loaded = false;
        $_SESSION['last_seen'] = time();
        Audit::log('login', 'user', (int)$user['id'], [], $user);
    }

    /** Neue Session-ID (Schutz vor Session-Fixation); auf der Kommandozeile ohne Wirkung. */
    private static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
    }

    public static function logout(): void
    {
        $_SESSION = [];
        self::regenerate();
        self::$user = null;
        self::$loaded = true;
    }

    /** Aktuell angemeldeter Benutzer inkl. verknüpfter Personalakte (falls vorhanden). */
    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $uid = (int)($_SESSION['uid'] ?? 0);
            self::$user = $uid ? self::load($uid) : null;
        }
        return self::$user;
    }

    /** Aktiven Benutzer mit Personalakten-Feldern laden (Session und App-Token). */
    public static function load(int $uid): ?array
    {
        return Db::one(
            'SELECT u.id, u.company_id, u.employee_id, u.email, u.role, u.locale, u.totp_enabled,
                    e.first_name, e.last_name, e.location_id, e.department_id, e.manager_id
               FROM hr_users u LEFT JOIN hr_employees e ON e.id = u.employee_id
              WHERE u.id = ? AND u.active = 1', [$uid]);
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
