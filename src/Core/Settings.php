<?php
declare(strict_types=1);

namespace Meridian\Core;

/** Mandanten-Einstellungen mit Standardwerten (Standard = datensparsam). */
final class Settings
{
    public const DEFAULTS = [
        // Ortsgenauigkeit: 'location' (nur Standort) oder 'city' (Stadt, nur mit Einwilligung)
        'globe.max_precision' => 'location',
        // Dürfen Mitarbeitende auf dem Globus Namen von Kolleg:innen sehen? Standard: nur Zahlen.
        'globe.employees_see_names' => '0',
        // Urlaubsfreigabe zweistufig (Teamleitung -> HR)?
        'absence.two_step' => '0',
        // Sicherheit
        'security.2fa_roles' => '',                 // z. B. "hr_lead,admin"
        'security.session_minutes' => '120',        // Abmeldung nach Inaktivität
        'security.password_min' => '10',
        // Recruiting
        'recruiting.career_page' => '1',
        // Auswertungen: Mindestgruppengröße (keine Rückschlüsse auf Einzelne)
        'reports.min_group' => '5',
        // Löschfristen in Tagen
        'retention.applications_days' => '180',
        'retention.audit_days' => '3650',
        'retention.access_days' => '730',
        'retention.login_attempts_days' => '1',
        'retention.rejected_absences_days' => '365',
        'retention.time_entries_days' => '1095',
    ];

    private static array $cache = [];

    public static function get(int $companyId, string $key): string
    {
        if (!isset(self::$cache[$companyId])) {
            self::$cache[$companyId] = [];
            foreach (Db::all('SELECT skey, svalue FROM hr_settings WHERE company_id = ?', [$companyId]) as $r) {
                self::$cache[$companyId][$r['skey']] = (string)$r['svalue'];
            }
        }
        return self::$cache[$companyId][$key] ?? self::DEFAULTS[$key] ?? '';
    }

    public static function set(int $companyId, string $key, string $value): void
    {
        Db::run('DELETE FROM hr_settings WHERE company_id = ? AND skey = ?', [$companyId, $key]);
        Db::insert('hr_settings', ['company_id' => $companyId, 'skey' => $key, 'svalue' => $value]);
        self::$cache[$companyId][$key] = $value;
    }

    public static function reset(): void
    {
        self::$cache = [];
    }
}
