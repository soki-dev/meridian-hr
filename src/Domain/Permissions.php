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
        'policies.manage'         => ['hr', 'hr_lead'],
        // Recruiting
        'jobs.request'            => ['lead', 'hr', 'hr_lead'],
        'jobs.approve'            => ['hr_lead', 'management'],
        'recruiting.manage'       => ['hr', 'hr_lead'],
        'recruiting.participate'  => ['lead'],              // nur Stellen, für die man zuständig ist
        // On-/Offboarding
        'onboarding.manage'       => ['hr', 'hr_lead'],
        'onboarding.it_tasks'     => ['admin'],
        // Dokumente
        'documents.manage'        => ['hr', 'hr_lead'],
        // Dienstreisen
        'trips.approve_team'      => ['lead'],
        'trips.approve_all'       => ['hr', 'hr_lead'],
        'trips.duty_of_care'      => ['hr', 'hr_lead'],
        // Spesen
        'expenses.approve_team'   => ['lead'],
        'expenses.approve_all'    => ['hr', 'hr_lead'],
        'expenses.pay'            => ['hr', 'hr_lead'],
        // Equipment & Qualifikationen
        'assets.manage'           => ['admin', 'hr', 'hr_lead'],
        'qualifications.manage'   => ['hr', 'hr_lead'],
        // Auswertungen (nur aggregiert)
        'reports.view'            => ['hr', 'hr_lead', 'management'],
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
