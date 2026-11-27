<?php
declare(strict_types=1);

namespace Meridian\Domain;

/**
 * Rollen und Berechtigungen. Grundsatz: so wenig wie nötig.
 * Die IT-Administration verwaltet System und Zugänge, sieht aber keine Personalakten.
 */
final class Permissions
{
    public const ROLES = ['employee', 'lead', 'hr', 'hr_lead', 'management', 'works_council', 'dpo', 'admin'];

    private const CAPS = [
        // Globus
        'globe.view'              => ['employee', 'lead', 'hr', 'hr_lead', 'management', 'admin'],
        'globe.names_team'        => ['lead'],
        'globe.names_all'         => ['hr', 'hr_lead'],
        // Personalakte
        'employees.view_team'     => ['lead'],
        'employees.view_all'      => ['hr', 'hr_lead'],
        'employees.edit'          => ['hr', 'hr_lead'],
        'employees.sensitive'     => ['hr_lead'],           // Bank, Steuer, SV, Gehalt
        // Abwesenheiten
        'absences.approve_team'   => ['lead'],
        'absences.approve_all'    => ['hr', 'hr_lead'],
        'absences.see_type'       => ['hr', 'hr_lead'],     // Teamleitung sieht nur „abwesend“ bei sensiblen Arten
        // Zeiten
        'time.approve_team'       => ['lead'],
        'time.approve_all'        => ['hr', 'hr_lead'],
        'time.export'             => ['hr', 'hr_lead'],
        // Aufgaben
        'tasks.assign'            => ['lead', 'hr', 'hr_lead'],
        // Portal
        'news.publish'            => ['hr', 'hr_lead', 'admin'],
        // Auswertungen (nur aggregiert)
        'reports.view'            => ['hr_lead', 'management'],
        // Verwaltung
        'admin.settings'          => ['admin', 'hr_lead'],
        'admin.users'             => ['admin', 'hr_lead'],
        'audit.view'              => ['admin', 'dpo', 'hr_lead'],
        'privacy.config_view'     => ['works_council', 'dpo', 'admin', 'hr_lead'],
    ];

    public static function can(string $role, string $cap): bool
    {
        return in_array($role, self::CAPS[$cap] ?? [], true);
    }

    /** Für die Transparenzseite: welche Rollen dürfen was? */
    public static function matrix(): array
    {
        return self::CAPS;
    }
}
