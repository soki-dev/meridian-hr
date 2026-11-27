<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;
use Meridian\Core\Settings;

/** Standardinhalte für eine neue Firma (Installer, Kommandozeile, Demo). Alles danach frei änderbar. */
final class Defaults
{
    public const ABSENCE_TYPES = [
        ['vacation', 'Urlaub', 'Vacation', 1, 0, 1, '#22a06b'],
        ['sick', 'Krankheit', 'Sick leave', 0, 1, 0, '#d64545'],
        ['flex', 'Gleittag', 'Flex day', 0, 0, 1, '#2f80ed'],
        ['special', 'Sonderurlaub', 'Special leave', 0, 0, 1, '#8e6bd6'],
        ['training', 'Fortbildung', 'Training', 0, 0, 1, '#c9a227'],
        ['parental', 'Elternzeit', 'Parental leave', 0, 0, 1, '#14a3b8'],
    ];

    public const DEPARTMENT_COLORS = ['#2f6bff', '#e8833a', '#22a06b', '#d6457a', '#6b5bd6', '#c9a227', '#14a3b8', '#5a6b7d'];

    /** Alles anlegen, was eine leere Firma braucht. */
    public static function install(int $companyId, bool $withTemplates = true): void
    {
        foreach (self::ABSENCE_TYPES as [$code, $de, $en, $vac, $sens, $appr, $color]) {
            if (!Db::value('SELECT id FROM hr_absence_types WHERE company_id = ? AND code = ?', [$companyId, $code])) {
                Db::insert('hr_absence_types', ['company_id' => $companyId, 'code' => $code, 'name_de' => $de, 'name_en' => $en,
                    'counts_vacation' => $vac, 'is_sensitive' => $sens, 'needs_approval' => $appr, 'color' => $color]);
            }
        }
        if (!Db::value('SELECT COUNT(*) FROM hr_per_diem_rates WHERE company_id = ?', [$companyId])) {
            Expenses::seedRates($companyId);
        }
        if ($withTemplates) {
            self::reviewTemplates($companyId);
            self::checklists($companyId);
            self::documentTemplates($companyId);
        }
    }

    public static function reviewTemplates(int $companyId): void
    {
        if (Db::value('SELECT COUNT(*) FROM hr_review_templates WHERE company_id = ?', [$companyId])) {
            return;
        }
        foreach ([
            ['Jahresgespräch', "# Rückblick\nWas ist dir im letzten Jahr besonders gut gelungen?\nWas war schwierig, was würdest du anders machen?\nWie bewertest du die Zusammenarbeit im Team?\n# Ziele\nWie sind deine Ziele gelaufen?\nWelche Ziele nimmst du dir für die nächsten 12 Monate vor?\n# Entwicklung\nWelche Fähigkeiten möchtest du ausbauen?\nWelche Unterstützung wünschst du dir von deiner Führungskraft?\n# Rahmen\nWie geht es dir mit Arbeitsbelastung und Arbeitszeit?"],
            ['Probezeitgespräch', "# Ankommen\nWie gut bist du angekommen?\nWas hat beim Einstieg geholfen, was hat gefehlt?\n# Aufgaben\nWie klar sind deine Aufgaben und Erwartungen?\nWo brauchst du noch Einarbeitung?\n# Ausblick\nWas nimmst du dir für die nächsten Monate vor?"],
            ['Kurz-Check-in (Quartal)', "Was lief seit dem letzten Gespräch gut?\nWo hakt es gerade?\nWas ist dein Fokus für das nächste Quartal?"],
        ] as [$name, $q]) {
            Db::insert('hr_review_templates', ['company_id' => $companyId, 'name' => $name, 'questions' => $q, 'created_at' => now()]);
        }
    }

    public static function checklists(int $companyId): void
    {
        if (Db::value('SELECT COUNT(*) FROM hr_checklist_templates WHERE company_id = ?', [$companyId])) {
            return;
        }
        $tpl = function (string $kind, string $name, array $items) use ($companyId) {
            $id = Db::insert('hr_checklist_templates', ['company_id' => $companyId, 'kind' => $kind, 'name' => $name, 'department_id' => null, 'location_id' => null]);
            foreach ($items as $i => [$title, $resp, $offset]) {
                Db::insert('hr_checklist_items', ['template_id' => $id, 'title' => $title, 'responsible' => $resp, 'due_offset_days' => $offset, 'sort' => $i]);
            }
        };
        $tpl('onboarding', 'Onboarding Standard', [
            ['Arbeitsvertrag unterschrieben zurück', 'hr', -21], ['Personalfragebogen & Steuer-ID einholen', 'hr', -14],
            ['Laptop & Handy bestellen', 'it', -14], ['E-Mail-Konto und Zugänge anlegen', 'it', -3], ['Zutrittskarte vorbereiten', 'facility', -2],
            ['Arbeitsplatz einrichten', 'facility', -1], ['Willkommensmail ans Team', 'lead', -1], ['Erster Tag: Begrüßung & Rundgang', 'lead', 0],
            ['Zugang zu Meridian HR einrichten (Einladung)', 'hr', 0], ['Datenschutz-Unterweisung', 'employee', 3], ['Arbeitsschutz-Unterweisung', 'employee', 5],
            ['Kaffee mit Buddy', 'buddy', 2], ['Ziele für die Probezeit vereinbaren', 'lead', 14], ['Feedbackgespräch nach 30 Tagen', 'lead', 30], ['Probezeitgespräch', 'lead', 150],
        ]);
        $tpl('offboarding', 'Offboarding Standard', [
            ['Kündigung bestätigen & Fristen prüfen', 'hr', -30], ['Resturlaub und Überstunden klären', 'hr', -21], ['Übergabe der Aufgaben planen', 'lead', -14],
            ['Exit-Gespräch führen', 'hr', -7], ['Arbeitszeugnis erstellen', 'hr', -5], ['Zugänge sperren', 'it', 0],
            ['Zutrittskarte und Schlüssel einsammeln', 'facility', 0], ['Abschied im Team', 'lead', 0], ['Personalakte archivieren (Fristen)', 'hr', 14],
        ]);
    }

    public static function documentTemplates(int $companyId): void
    {
        if (Db::value('SELECT COUNT(*) FROM hr_document_templates WHERE company_id = ?', [$companyId])) {
            return;
        }
        foreach ([
            ['Arbeitsbescheinigung', 'certificate', "# Arbeitsbescheinigung\n\n{{firma.name}}, {{heute}}\n\nHiermit bestätigen wir, dass **{{mitarbeiter.anrede_name}}**, geboren am {{mitarbeiter.geburtsdatum}}, seit dem {{mitarbeiter.eintritt}} in unserem Unternehmen als {{mitarbeiter.position}} beschäftigt ist.\n\nDas Arbeitsverhältnis ist {{vertrag.ende}}. Die regelmäßige wöchentliche Arbeitszeit beträgt {{vertrag.wochenstunden}} Stunden ({{vertrag.modell}}).\n\nDiese Bescheinigung wird auf Wunsch zur Vorlage bei Behörden ausgestellt.\n\n\n{{absender.name}}\nPersonalabteilung"],
            ['Bestätigung Änderung Wochenarbeitszeit', 'contract', "# Änderung Ihrer Arbeitszeit\n\n{{firma.name}}, {{heute}}\n\nLiebe:r {{mitarbeiter.vorname}} {{mitarbeiter.nachname}},\n\nwir bestätigen die Änderung Ihrer regelmäßigen wöchentlichen Arbeitszeit auf **{{vertrag.wochenstunden}} Stunden**. Ihr Urlaubsanspruch beträgt {{vertrag.urlaubstage}} Tage pro Jahr.\n\nAlle übrigen Bestimmungen Ihres Arbeitsvertrags bleiben unverändert.\n\nMit freundlichen Grüßen\n{{absender.name}}"],
            ['Einladung Exit-Gespräch', 'letter', "# Einladung zum Abschlussgespräch\n\nLiebe:r {{mitarbeiter.vorname}},\n\nzum Ende Ihrer Tätigkeit am {{mitarbeiter.austritt}} möchten wir uns gern Zeit für ein offenes Abschlussgespräch nehmen. Ihr Feedback hilft uns, besser zu werden. Das Gespräch ist freiwillig.\n\nHerzliche Grüße\n{{absender.name}}"],
            ['Zwischenzeugnis (Entwurf)', 'reference', "# Zwischenzeugnis\n\n{{mitarbeiter.anrede_name}}, geboren am {{mitarbeiter.geburtsdatum}}, ist seit dem {{mitarbeiter.eintritt}} als {{mitarbeiter.position}} in der Abteilung {{mitarbeiter.abteilung}} am Standort {{mitarbeiter.stadt}} für uns tätig.\n\n[Aufgabenbeschreibung ergänzen]\n\n[Leistungs- und Verhaltensbeurteilung ergänzen]\n\nDieses Zwischenzeugnis wird auf Wunsch von {{mitarbeiter.vorname}} {{mitarbeiter.nachname}} ausgestellt.\n\n{{mitarbeiter.stadt}}, {{heute}}\n\n{{absender.name}}"],
        ] as [$name, $cat, $body]) {
            Db::insert('hr_document_templates', ['company_id' => $companyId, 'name' => $name, 'category' => $cat, 'body' => $body, 'updated_by' => null, 'updated_at' => now()]);
        }
    }

    /**
     * Neue Firma mit Einstellungen, Standorten, Abteilungen und erster HR-Leitung anlegen (Installer).
     * @param array $setup ['company' => string, 'settings' => [key => value], 'locations' => [[name, city, country, region, lat, lng, tz]],
     *                     'departments' => string[], 'admin' => [first_name, last_name, email, password, job_title], 'locale' => 'de']
     * @return array{company_id:int,user_id:int}
     */
    public static function createCompany(array $setup): array
    {
        return Db::tx(function () use ($setup) {
            $cid = Db::insert('hr_companies', ['name' => mb_substr($setup['company'], 0, 190), 'created_at' => now()]);
            foreach ($setup['settings'] ?? [] as $k => $v) {
                Settings::set($cid, $k, (string)$v);
            }
            $locIds = [];
            foreach ($setup['locations'] ?? [] as [$name, $city, $country, $region, $lat, $lng, $tz]) {
                $locIds[] = Db::insert('hr_locations', ['company_id' => $cid, 'name' => mb_substr($name, 0, 190), 'city' => mb_substr($city, 0, 120),
                    'country' => strtoupper(substr($country, 0, 2)), 'region' => $region ? strtoupper(substr($region, 0, 10)) : null,
                    'lat' => (float)$lat, 'lng' => (float)$lng, 'timezone' => $tz, 'kind' => 'office', 'active' => 1]);
            }
            $deptIds = [];
            foreach (array_values($setup['departments'] ?? []) as $i => $name) {
                $deptIds[$name] = Db::insert('hr_departments', ['company_id' => $cid, 'name' => mb_substr($name, 0, 190), 'color' => self::DEPARTMENT_COLORS[$i % count(self::DEPARTMENT_COLORS)]]);
            }
            self::install($cid);
            $a = $setup['admin'];
            $hrDept = null;
            foreach ($deptIds as $name => $id) {
                if (preg_match('/personal|hr|human/i', $name)) {
                    $hrDept = $id;
                }
            }
            $empId = Db::insert('hr_employees', ['company_id' => $cid, 'first_name' => $a['first_name'], 'last_name' => $a['last_name'], 'email' => mb_strtolower($a['email']),
                'job_title' => $a['job_title'] ?: 'HR-Leitung', 'department_id' => $hrDept, 'location_id' => $locIds[0] ?? null, 'entry_date' => gmdate('Y-m-d'),
                'status' => 'active', 'city_consent' => 0, 'created_at' => now(), 'updated_at' => now()]);
            Db::insert('hr_contracts', ['employee_id' => $empId, 'start_date' => gmdate('Y-m-d'), 'weekly_hours' => 40, 'vacation_days' => 30, 'work_model' => 'fulltime', 'created_at' => now()]);
            $uid = Db::insert('hr_users', ['company_id' => $cid, 'employee_id' => $empId, 'email' => mb_strtolower($a['email']),
                'password_hash' => password_hash($a['password'], PASSWORD_DEFAULT), 'role' => 'hr_lead', 'locale' => $setup['locale'] ?? 'de',
                'active' => 1, 'password_changed_at' => now(), 'created_at' => now()]);
            Db::insert('hr_news', ['company_id' => $cid, 'title' => 'Willkommen bei Meridian HR',
                'body' => "Ab sofort erfasst ihr hier Arbeitszeiten, Urlaub und mehr. Auf der Seite „Meine Sichtbarkeit“ seht ihr jederzeit, was andere von euch sehen.",
                'location_id' => null, 'author_id' => $uid, 'published_at' => now()]);
            return ['company_id' => $cid, 'user_id' => $uid];
        });
    }
}
