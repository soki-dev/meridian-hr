<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;
use Meridian\Core\I18n;
use Meridian\Core\Mailer;

/**
 * Benachrichtigungen per E-Mail. Texte kommen aus lang/*.php (mail.<key>.subject / .body),
 * in der Sprache der Empfänger. Mails enthalten nie sensible Inhalte (z. B. keine Krankheitsgründe),
 * sondern nur einen Hinweis und einen Link in die App.
 */
final class Notify
{
    /** An einen Benutzer. $force = auch bei abgeschalteten Benachrichtigungen (Sicherheitsmails). */
    public static function user(int $userId, string $key, array $vars = [], string $link = '/', bool $force = false): void
    {
        $u = Db::one('SELECT u.id, u.company_id, u.email, u.locale, u.notify_email, u.notify_push, u.active, e.first_name, e.last_name
                        FROM hr_users u LEFT JOIN hr_employees e ON e.id = u.employee_id WHERE u.id = ?', [$userId]);
        if (!$u || (!$u['active'] && !$force)) {
            return;
        }
        $vars += ['name' => $u['first_name'] ?: $u['email']];
        if ($u['active'] && !str_contains($link, 'token=')) {
            // In der App anzeigen und ggf. aufs Handy schicken (nie Einmal-Links)
            [$subject, $body] = self::render((int)$u['company_id'], $u['locale'] ?: 'de', $key, $vars);
            Db::insert('hr_notifications', ['user_id' => (int)$u['id'], 'title' => mb_substr($subject, 0, 255), 'body' => Push::withoutGreeting($body),
                'link' => mb_substr($link, 0, 255), 'created_at' => now()]);
            if ((int)($u['notify_push'] ?? 1) === 1) {
                Push::queueForUser((int)$u['company_id'], (int)$u['id'], $subject, $body, $link);
            }
        }
        if (!$force && !(int)$u['notify_email']) {
            return;
        }
        self::send((int)$u['company_id'], $u['email'], trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: null, $u['locale'] ?: 'de', $key, $vars, $link);
    }

    public static function employee(int $employeeId, string $key, array $vars = [], string $link = '/'): void
    {
        $uid = Db::value('SELECT id FROM hr_users WHERE employee_id = ? AND active = 1', [$employeeId]);
        if ($uid) {
            self::user((int)$uid, $key, $vars, $link);
        }
    }

    /** Alle, die Anträge dieser Person im Bereich freigeben dürfen (Teamleitung bzw. HR). */
    public static function approvers(int $employeeId, string $area, string $key, array $vars = [], string $link = '/inbox'): void
    {
        $companyId = (int)Db::value('SELECT company_id FROM hr_employees WHERE id = ?', [$employeeId]);
        $users = Db::all('SELECT u.id, u.company_id, u.employee_id, u.role FROM hr_users u WHERE u.company_id = ? AND u.active = 1', [$companyId]);
        // Erst die direkte Ebene (Teamleitung); nur wenn es keine gibt, HR
        $team = array_filter($users, fn($u) => Permissions::can($u['role'], "$area.approve_team") && Team::canApprove($u, $employeeId, $area));
        $targets = $team ?: array_filter($users, fn($u) => Permissions::can($u['role'], "$area.approve_all") && Team::canApprove($u, $employeeId, $area));
        foreach ($targets as $t) {
            self::user((int)$t['id'], $key, $vars, $link);
        }
    }

    /** An alle aktiven Benutzer mit einem Recht. */
    public static function withCap(int $companyId, string $cap, string $key, array $vars = [], string $link = '/', ?int $exceptUserId = null): void
    {
        foreach (Db::all('SELECT id, role FROM hr_users WHERE company_id = ? AND active = 1', [$companyId]) as $u) {
            if (Permissions::can($u['role'], $cap) && (int)$u['id'] !== $exceptUserId) {
                self::user((int)$u['id'], $key, $vars, $link);
            }
        }
    }

    /** An eine externe Adresse (z. B. Bewerbende). */
    public static function external(int $companyId, string $email, ?string $name, string $locale, string $key, array $vars, string $link): void
    {
        self::send($companyId, $email, $name, $locale, $key, $vars, $link, false);
    }

    /** @return array{0:string,1:string} Betreff und Text in der Sprache der Empfänger */
    private static function render(int $companyId, string $locale, string $key, array $vars): array
    {
        $vars += ['company' => self::companyName($companyId)];
        return I18n::with($locale, fn() => [t("mail.$key.subject", $vars), t("mail.$key.body", $vars)]);
    }

    private static function companyName(int $companyId): string
    {
        return (string)preg_replace('/\s*\(Demo\)$/', '', (string)Db::value('SELECT name FROM hr_companies WHERE id = ?', [$companyId]));
    }

    private static function send(int $companyId, string $email, ?string $name, string $locale, string $key, array $vars, string $link, bool $internal = true): void
    {
        $vars += ['company' => self::companyName($companyId)];
        [$subject, $body, $button, $footer] = I18n::with($locale, fn() => [
            t("mail.$key.subject", $vars), t("mail.$key.body", $vars), t('mail.button'), t($internal ? 'mail.footer' : 'mail.footer_external', $vars),
        ]);
        $url = absolute_url($link);
        $text = $body . "\r\n\r\n" . $url . "\r\n\r\n-- \r\n" . $footer;
        $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $html = '<!doctype html><html><body style="font-family:system-ui,Segoe UI,Arial,sans-serif;background:#eef2f8;padding:24px;color:#15203a">'
            . '<div style="max-width:560px;margin:auto;background:#fff;border-radius:14px;padding:28px">'
            . '<p style="font-weight:700;color:#2f6bff;margin:0 0 16px">' . $h($vars['company']) . '</p>'
            . '<p style="line-height:1.6;margin:0 0 20px">' . nl2br($h($body)) . '</p>'
            . '<p><a href="' . $h($url) . '" style="display:inline-block;background:#2f6bff;color:#fff;text-decoration:none;padding:10px 18px;border-radius:10px;font-weight:600">' . $h($button) . '</a></p>'
            . '<p style="font-size:12px;color:#5b6780;margin-top:24px">' . $h($footer) . '</p></div></body></html>';
        Mailer::queue($companyId, $email, $name, $subject, $text, $html);
    }
}
