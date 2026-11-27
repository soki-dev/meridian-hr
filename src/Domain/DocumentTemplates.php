<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;

/**
 * Vorlagen mit Platzhaltern wie {{mitarbeiter.vorname}}. Der Text ist schlicht (Zeilen; „# “ = Überschrift,
 * **fett**). Alle eingesetzten Werte werden HTML-maskiert, Vorlagen können also kein HTML einschleusen.
 */
final class DocumentTemplates
{
    public const PLACEHOLDERS = [
        'firma.name', 'heute', 'mitarbeiter.anrede_name', 'mitarbeiter.vorname', 'mitarbeiter.nachname', 'mitarbeiter.personalnummer',
        'mitarbeiter.position', 'mitarbeiter.abteilung', 'mitarbeiter.standort', 'mitarbeiter.stadt', 'mitarbeiter.eintritt',
        'mitarbeiter.austritt', 'mitarbeiter.geburtsdatum', 'mitarbeiter.adresse', 'vertrag.beginn', 'vertrag.ende', 'vertrag.probezeit_ende',
        'vertrag.wochenstunden', 'vertrag.urlaubstage', 'vertrag.modell', 'vorgesetzt.name', 'absender.name',
    ];

    public static function values(int $employeeId, array $user): array
    {
        $e = Employees::find($employeeId, (int)$user['company_id']);
        if (!$e) {
            throw new \DomainException('error.not_found');
        }
        $c = Db::one('SELECT * FROM hr_contracts WHERE employee_id = ? ORDER BY start_date DESC LIMIT 1', [$employeeId]) ?? [];
        $f = Employees::fields($employeeId, $user);
        $city = $e['location_id'] ? Db::value('SELECT city FROM hr_locations WHERE id = ?', [$e['location_id']]) : '';
        $d = fn(?string $v) => $v ? (new \DateTimeImmutable($v))->format('d.m.Y') : '';
        $num = fn($v) => $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float)$v, 1, ',', ''), '0'), ',');
        $models = ['fulltime' => 'Vollzeit', 'parttime' => 'Teilzeit', 'minijob' => 'Minijob', 'working_student' => 'Werkstudent:in'];
        return [
            'firma.name' => (string)Db::value('SELECT name FROM hr_companies WHERE id = ?', [$user['company_id']]),
            'heute' => gmdate('d.m.Y'),
            'mitarbeiter.anrede_name' => $e['first_name'] . ' ' . $e['last_name'],
            'mitarbeiter.vorname' => $e['first_name'], 'mitarbeiter.nachname' => $e['last_name'],
            'mitarbeiter.personalnummer' => (string)$e['personnel_no'], 'mitarbeiter.position' => (string)$e['job_title'],
            'mitarbeiter.abteilung' => (string)$e['department'], 'mitarbeiter.standort' => (string)$e['location'], 'mitarbeiter.stadt' => (string)$city,
            'mitarbeiter.eintritt' => $d($e['entry_date']), 'mitarbeiter.austritt' => $d($e['exit_date']),
            'mitarbeiter.geburtsdatum' => $d($f['birth_date'] ?? null), 'mitarbeiter.adresse' => (string)($f['private_address'] ?? ''),
            'vertrag.beginn' => $d($c['start_date'] ?? null), 'vertrag.ende' => $c['end_date'] ?? null ? $d($c['end_date']) : 'unbefristet',
            'vertrag.probezeit_ende' => $d($c['probation_end'] ?? null), 'vertrag.wochenstunden' => $num($c['weekly_hours'] ?? null),
            'vertrag.urlaubstage' => $num($c['vacation_days'] ?? null), 'vertrag.modell' => $models[$c['work_model'] ?? ''] ?? '',
            'vorgesetzt.name' => $e['manager_id'] ? $e['manager_first'] . ' ' . $e['manager_last'] : '',
            'absender.name' => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')),
        ];
    }

    /** Vorlage füllen und als sicheres HTML zurückgeben. Fehlende Werte werden markiert. */
    public static function render(string $body, array $values): string
    {
        $html = '';
        foreach (preg_split('/\R/', $body) as $line) {
            $isHeading = str_starts_with($line, '# ');
            $text = $isHeading ? substr($line, 2) : $line;
            $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
            $text = preg_replace_callback('/\{\{\s*([a-z_.]+)\s*\}\}/', function ($m) use ($values) {
                if (!array_key_exists($m[1], $values)) {
                    return '<mark>{{' . $m[1] . '}}</mark>';
                }
                $v = (string)$values[$m[1]];
                return $v === '' ? '<mark>[' . htmlspecialchars($m[1]) . ' fehlt]</mark>' : htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
            }, $text);
            $text = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
            $html .= $isHeading ? "<h2>$text</h2>\n" : ($text === '' ? "<br>\n" : "<p>$text</p>\n");
        }
        return $html;
    }

    public static function standalone(string $title, string $bodyHtml): string
    {
        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        return "<!doctype html>\n<html lang=\"de\"><head><meta charset=\"utf-8\"><title>$t</title>"
            . '<style>body{font:12pt/1.5 Georgia,serif;max-width:17cm;margin:2cm auto;color:#111}h2{font-size:14pt;margin:1.2em 0 .4em}p{margin:0 0 .4em}mark{background:#ffe9a8}</style>'
            . "</head><body>\n$bodyHtml</body></html>";
    }
}
