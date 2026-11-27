<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\Mailer;
use Meridian\Core\Settings;

/** Passwortregeln, Einmal-Links (Einladung, Passwort vergessen) und 2FA-Pflicht. */
final class Accounts
{
    public static function minLength(int $companyId): int
    {
        return max(8, (int)Settings::get($companyId, 'security.password_min'));
    }

    /** @throws \DomainException */
    public static function validatePassword(int $companyId, string $password, string $email = ''): void
    {
        if (mb_strlen($password) < self::minLength($companyId)) {
            throw new \DomainException('password.too_short');
        }
        $lower = mb_strtolower($password);
        $local = mb_strtolower((string)strtok($email, '@'));
        if (in_array($lower, ['passwort123', 'password123', '1234567890', 'qwertzuiop', 'meridianhr1'], true)
            || ($email !== '' && mb_strlen($local) >= 5 && str_contains($lower, $local))) {
            throw new \DomainException('password.too_weak');
        }
    }

    public static function setPassword(int $userId, string $password): void
    {
        Db::update('hr_users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'password_changed_at' => now()], ['id' => $userId]);
        Db::run('UPDATE hr_user_tokens SET used_at = ? WHERE user_id = ? AND used_at IS NULL', [now(), $userId]);
        // Neues Passwort: angemeldete Handys müssen sich neu anmelden
        Db::run('UPDATE hr_api_tokens SET revoked_at = ?, push_token = NULL WHERE user_id = ? AND revoked_at IS NULL', [now(), $userId]);
    }

    /** Einmal-Link erzeugen. Gibt den Klartext-Token zurück (nur für die Mail). */
    public static function createToken(int $userId, string $purpose, int $hours): string
    {
        $token = bin2hex(random_bytes(32));
        Db::insert('hr_user_tokens', ['user_id' => $userId, 'purpose' => $purpose, 'token_hash' => hash('sha256', $token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + $hours * 3600), 'created_at' => now()]);
        return $token;
    }

    /** Gültigen, unbenutzten Token finden. */
    public static function findToken(string $token, string $purpose): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        return Db::one('SELECT t.*, u.email, u.company_id, u.active FROM hr_user_tokens t JOIN hr_users u ON u.id = t.user_id
                         WHERE t.token_hash = ? AND t.purpose = ? AND t.used_at IS NULL AND t.expires_at > ?', [hash('sha256', $token), $purpose, now()]);
    }

    /** „Passwort vergessen“: schickt einen Link, verrät aber nie, ob es das Konto gibt. */
    public static function requestReset(string $email): void
    {
        $u = Db::one('SELECT id FROM hr_users WHERE email = ? AND active = 1', [mb_strtolower(trim($email))]);
        if ($u) {
            $token = self::createToken((int)$u['id'], 'reset', 1);
            Notify::user((int)$u['id'], 'password_reset', [], '/password/reset?token=' . $token, true);
        }
    }

    /** Zugang per Einladung: Mail mit Link zum Setzen des Passworts (7 Tage gültig). */
    public static function invite(int $userId): string
    {
        $token = self::createToken($userId, 'invite', 24 * 7);
        Notify::user($userId, 'invite', [], '/password/reset?token=' . $token . '&invite=1', true);
        Audit::log('user.invited', 'user', $userId);
        return $token;
    }

    /** Muss diese Rolle 2FA nutzen? */
    public static function twoFactorRequired(int $companyId, string $role): bool
    {
        $roles = array_filter(array_map('trim', explode(',', Settings::get($companyId, 'security.2fa_roles'))));
        return in_array($role, $roles, true);
    }

    public static function mailAvailable(): bool
    {
        return Mailer::enabled();
    }
}
