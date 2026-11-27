<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Settings;

/**
 * Module lassen sich je Firma ein- und ausschalten (Installer und Verwaltung).
 * Abgeschaltete Module verschwinden aus der Navigation, ihre Seiten antworten mit 404.
 * Grundfunktionen (Übersicht, Personalakte, Verwaltung, Datenschutz, Konto) sind immer aktiv.
 */
final class Modules
{
    /** Schlüssel => Routen-Präfixe */
    public const ALL = [
        'globe'       => ['/globe', '/api/globe'],
        'time'        => ['/time'],
        'absences'    => ['/absences'],
        'tasks'       => ['/tasks'],
        'news'        => ['/news'],
        'org'         => ['/org'],
        'recruiting'  => ['/recruiting'],
        'career'      => ['/karriere', '/bewerbung'],
        'onboarding'  => ['/onboarding'],
        'documents'   => ['/documents'],
        'policies'    => ['/policies'],
        'trips'       => ['/trips', '/inbox/trip'],
        'expenses'    => ['/expenses', '/inbox/expense'],
        'performance' => ['/performance', '/reviews', '/goals', '/one-on-ones', '/kudos'],
        'assets'      => ['/assets'],
        'reports'     => ['/reports'],
    ];

    /** Module, die von anderen abhängen. */
    public const REQUIRES = ['career' => 'recruiting', 'expenses' => 'trips'];

    public static function on(int $companyId, string $module): bool
    {
        if (!isset(self::ALL[$module])) {
            return true;
        }
        if (isset(self::REQUIRES[$module]) && !self::on($companyId, self::REQUIRES[$module])) {
            return false;
        }
        return Settings::get($companyId, 'module.' . $module) !== '0';
    }

    /** Gehört der Pfad zu einem abgeschalteten Modul? */
    public static function blocks(int $companyId, string $path): bool
    {
        foreach (self::ALL as $module => $prefixes) {
            foreach ($prefixes as $p) {
                if (($path === $p || str_starts_with($path, $p . '/') || str_starts_with($path, $p . '?')) && !self::on($companyId, $module)) {
                    // Karriereseite ist eigene Einstellung, Recruiting intern bleibt davon unberührt
                    return true;
                }
            }
        }
        return false;
    }
}
