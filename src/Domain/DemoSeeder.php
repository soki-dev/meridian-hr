<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;

/**
 * Demo-Firma für Präsentationen und Tests. Alle Personen sind frei erfunden.
 * Zufallswerte sind fest geseedet, damit die Demo reproduzierbar ist.
 */
final class DemoSeeder
{
    public const PASSWORD = 'meridian-demo';

    public const ACCOUNTS = [
        'ma@demo.test'      => ['employee', 'Mitarbeiterin (Vertrieb)'],
        'lead@demo.test'    => ['lead', 'Teamleitung Vertrieb'],
        'hr@demo.test'      => ['hr', 'Personalerin'],
        'hrlead@demo.test'  => ['hr_lead', 'HR-Leitung'],
        'gf@demo.test'      => ['management', 'Geschäftsführung'],
        'admin@demo.test'   => ['admin', 'IT-Administration'],
        'br@demo.test'      => ['works_council', 'Betriebsrat'],
        'dsb@demo.test'     => ['dpo', 'Datenschutzbeauftragte'],
    ];

    private const FIRST = ['Lena', 'Jonas', 'Mia', 'Elias', 'Emma', 'Noah', 'Hannah', 'Leon', 'Sofia', 'Paul', 'Lea', 'Finn',
        'Clara', 'Ben', 'Amira', 'Luca', 'Ida', 'Mats', 'Leonie', 'Emil', 'Aylin', 'Theo', 'Nora', 'Karim', 'Greta', 'Milan',
        'Yara', 'Oskar', 'Lina', 'Jakob', 'Zoe', 'David', 'Marta', 'Tim', 'Selin', 'Anton', 'Fatima', 'Henry', 'Julia', 'Rafael',
        'Ana', 'Kenji', 'Priya', 'Tomás', 'Ingrid', 'Mei', 'Lucas', 'Beatriz'];
    private const LAST = ['Becker', 'Schulz', 'Wagner', 'Hoffmann', 'Koch', 'Richter', 'Klein', 'Wolf', 'Neumann', 'Schwarz',
        'Zimmermann', 'Braun', 'Krüger', 'Hartmann', 'Lange', 'Werner', 'Krause', 'Lehmann', 'Kaya', 'Yilmaz', 'Nowak', 'Santos',
        'Silva', 'Tanaka', 'Rossi', 'Novak', 'Berg', 'Lindqvist', 'Okafor', 'Haddad', 'Sato', 'Costa', 'Ferreira', 'Weber'];

    public static function run(): array
    {
        mt_srand(2026);
        $now = now();
        $cid = Db::insert('hr_companies', ['name' => 'Nordwind Logistik GmbH (Demo)', 'created_at' => $now]);

        $locs = [];
        foreach ([
            ['Zentrale Berlin', 'Berlin', 'DE', 'BE', 52.5200, 13.4050, 'Europe/Berlin'],
            ['Büro Hamburg', 'Hamburg', 'DE', 'HH', 53.5511, 9.9937, 'Europe/Berlin'],
            ['Büro München', 'München', 'DE', 'BY', 48.1351, 11.5820, 'Europe/Berlin'],
            ['Lager Köln', 'Köln', 'DE', 'NW', 50.9375, 6.9603, 'Europe/Berlin'],
            ['Büro Wien', 'Wien', 'AT', null, 48.2082, 16.3738, 'Europe/Vienna'],
            ['Büro Zürich', 'Zürich', 'CH', null, 47.3769, 8.5417, 'Europe/Zurich'],
            ['Hub Lissabon', 'Lissabon', 'PT', null, 38.7223, -9.1393, 'Europe/Lisbon'],
            ['Office New York', 'New York', 'US', null, 40.7128, -74.0060, 'America/New_York'],
            ['Escritório São Paulo', 'São Paulo', 'BR', null, -23.5505, -46.6333, 'America/Sao_Paulo'],
            ['Office Singapur', 'Singapur', 'SG', null, 1.3521, 103.8198, 'Asia/Singapore'],
        ] as [$name, $city, $country, $region, $lat, $lng, $tz]) {
            $locs[$city] = Db::insert('hr_locations', compact('name', 'city', 'country', 'region', 'lat', 'lng') + [
                'company_id' => $cid, 'timezone' => $tz, 'kind' => str_starts_with($name, 'Lager') ? 'site' : 'office', 'active' => 1]);
        }

        $depts = [];
        foreach ([['Geschäftsführung', '#6b5bd6'], ['Personal', '#d6457a'], ['IT', '#2f80ed'], ['Vertrieb', '#e8833a'],
                  ['Logistik', '#22a06b'], ['Marketing', '#c9a227'], ['Finanzen', '#5a6b7d'], ['Kundenservice', '#14a3b8']] as [$n, $c]) {
            $depts[$n] = Db::insert('hr_departments', ['company_id' => $cid, 'name' => $n, 'color' => $c]);
        }

        foreach ([
            ['vacation', 'Urlaub', 'Vacation', 1, 0, 1, '#22a06b'],
            ['sick', 'Krankheit', 'Sick leave', 0, 1, 0, '#d64545'],
            ['flex', 'Gleittag', 'Flex day', 0, 0, 1, '#2f80ed'],
            ['special', 'Sonderurlaub', 'Special leave', 0, 0, 1, '#8e6bd6'],
            ['training', 'Fortbildung', 'Training', 0, 0, 1, '#c9a227'],
            ['parental', 'Elternzeit', 'Parental leave', 0, 0, 1, '#14a3b8'],
        ] as [$code, $de, $en, $vac, $sens, $appr, $color]) {
            Db::insert('hr_absence_types', ['company_id' => $cid, 'code' => $code, 'name_de' => $de, 'name_en' => $en,
                'counts_vacation' => $vac, 'is_sensitive' => $sens, 'needs_approval' => $appr, 'color' => $color]);
        }
        $type = fn(string $code) => (int)Db::value('SELECT id FROM hr_absence_types WHERE company_id = ? AND code = ?', [$cid, $code]);

        // Personen: [Vorname, Nachname, Titel, Abteilung, Stadt, Vorgesetzte(r) (Schlüssel), Sprachen, Schlüssel]
        $people = [
            ['Katharina', 'Engel', 'Geschäftsführerin', 'Geschäftsführung', 'Berlin', null, 'de,en,fr', 'ceo'],
            ['Miriam', 'Albers', 'Leitung Personal', 'Personal', 'Berlin', 'ceo', 'de,en', 'hrlead'],
            ['Deniz', 'Aydın', 'HR Business Partner', 'Personal', 'Berlin', 'hrlead', 'de,en,tr', 'hr'],
            ['Sven', 'Kowalski', 'Leitung IT', 'IT', 'Hamburg', 'ceo', 'de,en,pl', 'itlead'],
            ['Robin', 'Hagen', 'Systemadministrator', 'IT', 'Hamburg', 'itlead', 'de,en', 'admin'],
            ['Tobias', 'Brandt', 'Teamleitung Vertrieb', 'Vertrieb', 'München', 'ceo', 'de,en,es', 'lead'],
            ['Lisa', 'Morgenstern', 'Account Managerin', 'Vertrieb', 'München', 'lead', 'de,en', 'ma'],
            ['Paula', 'Reiter', 'Betriebsratsvorsitzende', 'Logistik', 'Köln', 'loglead', 'de', 'br'],
            ['Nils', 'Petersen', 'Datenschutzbeauftragter', 'Finanzen', 'Berlin', 'ceo', 'de,en', 'dsb'],
            ['Jana', 'Vogt', 'Leitung Logistik', 'Logistik', 'Köln', 'ceo', 'de,en,nl', 'loglead'],
            ['Marco', 'Ferreira', 'Country Manager Portugal', 'Vertrieb', 'Lissabon', 'lead', 'pt,en,es', 'pt'],
            ['Emily', 'Carter', 'Country Manager USA', 'Vertrieb', 'New York', 'lead', 'en,es', 'us'],
            ['Gabriel', 'Souza', 'Key Account LATAM', 'Vertrieb', 'São Paulo', 'lead', 'pt,es,en', 'br_sales'],
            ['Wei', 'Lim', 'Country Manager APAC', 'Vertrieb', 'Singapur', 'lead', 'en,zh,ms', 'sg'],
        ];
        $deptCity = ['Personal' => ['Berlin'], 'IT' => ['Hamburg', 'Berlin', 'Lissabon'], 'Vertrieb' => ['München', 'Wien', 'Zürich', 'New York', 'São Paulo', 'Singapur'],
            'Logistik' => ['Köln', 'Hamburg', 'Lissabon', 'São Paulo'], 'Marketing' => ['Berlin', 'Wien'], 'Finanzen' => ['Berlin', 'Zürich'], 'Kundenservice' => ['Lissabon', 'Köln', 'Berlin']];
        $deptLead = ['Personal' => 'hrlead', 'IT' => 'itlead', 'Vertrieb' => 'lead', 'Logistik' => 'loglead', 'Marketing' => 'ceo', 'Finanzen' => 'ceo', 'Kundenservice' => 'loglead'];
        $titles = ['Personal' => ['Personalreferentin', 'Recruiterin', 'Payroll-Spezialist'], 'IT' => ['Softwareentwickler', 'IT-Support', 'Data Engineer'],
            'Vertrieb' => ['Account Manager', 'Sales Development', 'Key Account Managerin'], 'Logistik' => ['Disponent', 'Lagerleitung', 'Fachkraft Lagerlogistik'],
            'Marketing' => ['Content Managerin', 'Performance Marketing'], 'Finanzen' => ['Buchhalterin', 'Controller'], 'Kundenservice' => ['Kundenberaterin', 'Teamkoordination Service']];
        $i = 0;
        while (count($people) < 52) {
            $dept = array_keys($deptCity)[$i % count($deptCity)];
            $city = $deptCity[$dept][mt_rand(0, count($deptCity[$dept]) - 1)];
            $people[] = [self::FIRST[$i % count(self::FIRST)], self::LAST[($i * 7 + 3) % count(self::LAST)],
                $titles[$dept][mt_rand(0, count($titles[$dept]) - 1)], $dept, $city, $deptLead[$dept],
                ['de,en', 'de', 'en', 'de,en,es', 'pt,en', 'de,fr'][mt_rand(0, 5)], 'p' . $i];
            $i++;
        }

        $ids = [];
        foreach ($people as $n => [$first, $last, $title, $dept, $city]) {
            $entry = sprintf('%04d-%02d-%02d', mt_rand(2012, 2026), mt_rand(1, 12), mt_rand(1, 28));
            if ($entry > gmdate('Y-m-d')) {
                $entry = gmdate('Y-m-d', strtotime('-40 days'));
            }
            $id = Db::insert('hr_employees', [
                'company_id' => $cid, 'personnel_no' => sprintf('NW-%04d', 1001 + $n), 'first_name' => $first, 'last_name' => $last,
                'email' => mb_strtolower(self::ascii($first) . '.' . self::ascii($last)) . '@nordwind.example', 'phone' => '+49 30 5550' . sprintf('%03d', $n),
                'job_title' => $title, 'department_id' => $depts[$dept], 'location_id' => $locs[$city], 'manager_id' => null,
                'languages' => $people[$n][6], 'entry_date' => $entry, 'status' => 'active', 'city_consent' => 0,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $ids[$people[$n][7]] = $id;
            $probation = (new \DateTimeImmutable($entry))->modify('+6 months')->format('Y-m-d');
            $fixed = $n % 9 === 4 ? gmdate('Y-m-d', strtotime('+' . (20 + $n) . ' days')) : null;
            Db::insert('hr_contracts', ['employee_id' => $id, 'start_date' => $entry, 'end_date' => $fixed, 'probation_end' => $probation,
                'weekly_hours' => $n % 7 === 3 ? 30 : 40, 'vacation_days' => 30, 'work_model' => $n % 7 === 3 ? 'parttime' : 'fulltime',
                'cost_center' => 'KST-' . (100 + array_search($dept, array_keys($depts), true) * 10), 'created_at' => $now]);
            Employees::setField($id, 'birth_date', sprintf('%04d-%02d-%02d', mt_rand(1965, 2001), mt_rand(1, 12), mt_rand(1, 28)));
            Employees::setField($id, 'emergency_contact', 'Angehörige · +49 170 000' . sprintf('%04d', $n));
            Employees::setField($id, 'iban', 'DE89 3704 0044 0532 0130 ' . sprintf('%02d', $n % 100));
            Employees::setField($id, 'salary_annual', (string)(42000 + mt_rand(0, 60) * 1000));
        }
        foreach ($people as $p) {
            if ($p[5]) {
                Db::update('hr_employees', ['manager_id' => $ids[$p[5]]], ['id' => $ids[$p[7]]]);
            }
        }
        // Zwei neue Kolleg:innen mit Probezeitende in Kürze (für das Fristen-Radar)
        foreach (['p3' => 12, 'p10' => 30] as $key => $daysAhead) {
            if (isset($ids[$key])) {
                $entry = gmdate('Y-m-d', strtotime('+' . $daysAhead . ' days -6 months'));
                Db::update('hr_employees', ['entry_date' => $entry], ['id' => $ids[$key]]);
                Db::run('UPDATE hr_contracts SET start_date = ?, probation_end = ? WHERE employee_id = ?',
                    [$entry, gmdate('Y-m-d', strtotime("+$daysAhead days")), $ids[$key]]);
            }
        }

        // Benutzerkonten
        $hash = password_hash(self::PASSWORD, PASSWORD_DEFAULT);
        $keyFor = ['ma@demo.test' => 'ma', 'lead@demo.test' => 'lead', 'hr@demo.test' => 'hr', 'hrlead@demo.test' => 'hrlead',
            'gf@demo.test' => 'ceo', 'admin@demo.test' => 'admin', 'br@demo.test' => 'br', 'dsb@demo.test' => 'dsb'];
        $users = [];
        foreach (self::ACCOUNTS as $email => [$role]) {
            $users[$email] = Db::insert('hr_users', ['company_id' => $cid, 'employee_id' => $ids[$keyFor[$email]], 'email' => $email,
                'password_hash' => $hash, 'role' => $role, 'locale' => 'de', 'active' => 1, 'created_at' => $now]);
        }

        // Aufgaben
        $taskPool = [
            'Personal' => ['Onboarding Q1 vorbereiten', 'Stellenanzeige Lagerlogistik', 'Gehaltsrunde 2027 planen'],
            'IT' => ['Laptop-Rollout Lissabon', 'SSO-Anbindung testen', 'Backup-Konzept prüfen'],
            'Vertrieb' => ['Angebot Hafen Rotterdam', 'Kundentermin Alpenmilch', 'Pipeline-Review Q4', 'Rahmenvertrag LATAM', 'Messe Singapur vorbereiten'],
            'Logistik' => ['Inventur Lager Köln', 'Tourenplanung KW 49', 'Gefahrgutschulung organisieren'],
            'Marketing' => ['Newsletter Dezember', 'Kampagne „Grüne Lieferkette“'],
            'Finanzen' => ['Monatsabschluss November', 'Reisekosten prüfen'],
            'Kundenservice' => ['Ticket-Rückstand abbauen', 'FAQ überarbeiten'],
            'Geschäftsführung' => ['Strategie 2027', 'Beiratssitzung'],
        ];
        $taskIds = [];
        foreach ($people as $p) {
            $pool = $taskPool[$p[3]];
            $count = mt_rand(1, 3);
            for ($k = 0; $k < $count; $k++) {
                $taskIds[$ids[$p[7]]][] = Db::insert('hr_tasks', ['company_id' => $cid, 'assignee_id' => $ids[$p[7]],
                    'created_by' => $users['lead@demo.test'], 'title' => $pool[($k + mt_rand(0, 9)) % count($pool)],
                    'project' => $p[3], 'status' => 'open', 'due_date' => gmdate('Y-m-d', strtotime('+' . mt_rand(2, 30) . ' days')),
                    'created_at' => $now, 'updated_at' => $now]);
            }
        }

        // Abwesenheiten
        $today = gmdate('Y-m-d');
        $abs = function (string $key, string $code, int $from, int $to, string $status) use ($ids, $type, $now) {
            $s = gmdate('Y-m-d', strtotime("$from days"));
            $e = gmdate('Y-m-d', strtotime("$to days"));
            Db::insert('hr_absences', ['employee_id' => $ids[$key], 'type_id' => $type($code), 'start_date' => $s, 'end_date' => $e,
                'half_day' => 0, 'days' => VacationCalculator::workingDays($s, $e), 'status' => $status, 'created_at' => $now]);
        };
        $abs('p5', 'vacation', -2, 4, 'approved');
        $abs('p12', 'sick', -1, 1, 'reported');
        $abs('ma', 'vacation', -120, -110, 'approved');
        $abs('ma', 'vacation', 24, 30, 'pending');
        $abs('pt', 'vacation', 10, 17, 'pending');
        $abs('p19', 'training', 3, 4, 'pending');
        $abs('p26', 'vacation', 1, 8, 'approved');
        $abs('us', 'flex', 5, 5, 'pending');

        // Wer ist gerade eingestempelt? (Lisa = ma@demo bleibt ausgestempelt, damit man es ausprobieren kann)
        $absentToday = array_map('intval', array_column(Db::all("SELECT employee_id FROM hr_absences WHERE status IN ('approved','reported') AND start_date <= ? AND end_date >= ?", [$today, $today]), 'employee_id'));
        foreach ($people as $p) {
            $eid = $ids[$p[7]];
            if ($p[7] === 'ma' || in_array($eid, $absentToday, true) || mt_rand(1, 100) > 72) {
                continue;
            }
            $roll = mt_rand(1, 100);
            $place = $roll <= 55 ? 'office' : ($roll <= 80 ? 'home' : ($roll <= 90 ? 'client' : 'travel'));
            $loc = $locs[$p[4]];
            if ($place === 'travel' || $place === 'client') {
                $others = array_values(array_diff($locs, [$loc]));
                $loc = $place === 'travel' ? $others[mt_rand(0, count($others) - 1)] : $loc;
            }
            $task = $taskIds[$eid][0] ?? null;
            $start = gmdate('Y-m-d H:i:s', time() - mt_rand(40, 400) * 60);
            $entryId = Db::insert('hr_time_entries', ['employee_id' => $eid, 'started_at' => $start, 'work_place' => $place, 'location_id' => $loc,
                'task_id' => $task, 'source' => 'web', 'created_at' => $start]);
            $onBreak = mt_rand(1, 100) <= 6;
            if ($onBreak) {
                Db::insert('hr_breaks', ['time_entry_id' => $entryId, 'started_at' => gmdate('Y-m-d H:i:s', time() - 600)]);
            }
            Db::insert('hr_presence', ['employee_id' => $eid, 'company_id' => $cid, 'status' => $onBreak ? 'break' : $place, 'location_id' => $loc,
                'home_location_id' => $locs[$p[4]], 'task_label' => $task ? Db::value('SELECT title FROM hr_tasks WHERE id = ?', [$task]) : null, 'updated_at' => $start]);
            if ($task) {
                Db::update('hr_tasks', ['status' => 'in_progress'], ['id' => $task]);
            }
        }

        // Zeitverlauf der letzten zwei Wochen für Lisa (inkl. eines zu langen Tages ohne Pause)
        for ($d = 14; $d >= 1; $d--) {
            $day = strtotime("-$d days");
            if ((int)gmdate('N', $day) > 5) {
                continue;
            }
            $long = $d === 3;
            $start = gmdate('Y-m-d', $day) . ' ' . ($long ? '06:00:00' : sprintf('07:%02d:00', mt_rand(0, 50)));
            $end = gmdate('Y-m-d H:i:s', strtotime($start . ' UTC') + ($long ? 630 : mt_rand(470, 540)) * 60);
            $eid = Db::insert('hr_time_entries', ['employee_id' => $ids['ma'], 'started_at' => $start, 'ended_at' => $end,
                'work_place' => $d % 3 === 0 ? 'home' : 'office', 'location_id' => $locs['München'], 'source' => 'web', 'created_at' => $start]);
            if (!$long) {
                $bs = gmdate('Y-m-d H:i:s', strtotime($start . ' UTC') + 240 * 60);
                Db::insert('hr_breaks', ['time_entry_id' => $eid, 'started_at' => $bs, 'ended_at' => gmdate('Y-m-d H:i:s', strtotime($bs . ' UTC') + 35 * 60)]);
            }
        }
        // Ein offener Korrekturantrag im Team
        $last = Db::one('SELECT id, started_at, ended_at FROM hr_time_entries WHERE employee_id = ? AND ended_at IS NOT NULL ORDER BY started_at DESC LIMIT 1', [$ids['ma']]);
        if ($last) {
            Db::insert('hr_time_corrections', ['employee_id' => $ids['ma'], 'time_entry_id' => $last['id'], 'requested_start' => $last['started_at'],
                'requested_end' => gmdate('Y-m-d H:i:s', strtotime($last['ended_at'] . ' UTC') + 45 * 60),
                'reason' => 'Ausstempeln vergessen, Kundentelefonat bis 17:45.', 'status' => 'pending', 'created_at' => $now]);
        }

        foreach ([
            ['Willkommen bei Meridian HR', "Ab sofort erfasst ihr eure Arbeitszeit hier. Auf der Seite „Meine Sichtbarkeit“ seht ihr jederzeit, was andere von euch sehen.", null],
            ['Betriebsvereinbarung Zeiterfassung', "Die Betriebsvereinbarung ist unterschrieben. Ortung bleibt aus: Angezeigt wird nur der Standort, den ihr beim Einstempeln wählt.", null],
            ['Weihnachtsfeier Köln', "Am 12.12. ab 17 Uhr im Lager Köln, Anmeldung bis 5.12. bei Jana.", $locs['Köln']],
        ] as $k => [$title, $body, $loc]) {
            Db::insert('hr_news', ['company_id' => $cid, 'title' => $title, 'body' => $body, 'location_id' => $loc,
                'author_id' => $users['hr@demo.test'], 'published_at' => gmdate('Y-m-d H:i:s', time() - $k * 86400 * 3)]);
        }

        self::phase2($cid, $ids, $users, $locs, $depts);
        self::phase3($cid, $ids, $users);

        return ['company_id' => $cid, 'users' => $users, 'employees' => $ids];
    }

    /** Demo-Daten für Recruiting, On-/Offboarding, Dokumente, Richtlinien, Reisen, Equipment. */
    private static function phase2(int $cid, array $ids, array $users, array $locs, array $depts): void
    {
        $now = now();
        $day = fn(int $offset) => gmdate('Y-m-d', strtotime(($offset >= 0 ? '+' : '') . $offset . ' days'));
        $hr = ['id' => $users['hr@demo.test'], 'company_id' => $cid, 'role' => 'hr', 'employee_id' => $ids['hr'], 'first_name' => 'Deniz', 'last_name' => 'Aydın'];
        $pdf = fn(string $title) => "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj "
            . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj "
            . '4 0 obj<</Length ' . (strlen($title) + 30) . ">>stream\nBT /F1 18 Tf 60 780 Td (" . $title . ") Tj ET\nendstream endobj "
            . "5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

        // --- Checklisten-Vorlagen ---
        $tpl = function (string $kind, string $name, ?int $dept, array $items) use ($cid) {
            $id = Db::insert('hr_checklist_templates', ['company_id' => $cid, 'kind' => $kind, 'name' => $name, 'department_id' => $dept, 'location_id' => null]);
            foreach ($items as $i => [$title, $resp, $offset]) {
                Db::insert('hr_checklist_items', ['template_id' => $id, 'title' => $title, 'responsible' => $resp, 'due_offset_days' => $offset, 'sort' => $i]);
            }
            return $id;
        };
        $onb = $tpl('onboarding', 'Onboarding Standard', null, [
            ['Arbeitsvertrag unterschrieben zurück', 'hr', -21], ['Personalfragebogen & Steuer-ID einholen', 'hr', -14],
            ['Laptop & Handy bestellen', 'it', -14], ['E-Mail-Konto und Zugänge anlegen', 'it', -3], ['Zutrittskarte vorbereiten', 'facility', -2],
            ['Arbeitsplatz einrichten', 'facility', -1], ['Willkommensmail ans Team', 'lead', -1], ['Erster Tag: Begrüßung & Rundgang', 'lead', 0],
            ['Datenschutz-Unterweisung', 'employee', 3], ['Arbeitsschutz-Unterweisung', 'employee', 5], ['Kaffee mit Buddy', 'buddy', 2],
            ['Feedbackgespräch nach 30 Tagen', 'lead', 30], ['Ziele für die Probezeit vereinbaren', 'lead', 14], ['Probezeit-Gespräch', 'lead', 150],
        ]);
        $tpl('onboarding', 'Onboarding Logistik (Lager)', $depts['Logistik'], [
            ['Arbeitsvertrag unterschrieben zurück', 'hr', -21], ['Sicherheitsschuhe & Arbeitskleidung', 'facility', -3],
            ['Staplerschein prüfen', 'hr', -7], ['Gefahrgut-Unterweisung', 'lead', 2], ['Einweisung Lagerverwaltung', 'buddy', 1],
            ['Ersthelfer & Fluchtwege zeigen', 'lead', 0], ['Feedbackgespräch nach 30 Tagen', 'lead', 30],
        ]);
        $off = $tpl('offboarding', 'Offboarding Standard', null, [
            ['Kündigung bestätigen & Fristen prüfen', 'hr', -30], ['Resturlaub und Überstunden klären', 'hr', -21],
            ['Übergabe der Aufgaben planen', 'lead', -14], ['Exit-Gespräch führen', 'hr', -7], ['Arbeitszeugnis erstellen', 'hr', -5],
            ['Zugänge sperren', 'it', 0], ['Zutrittskarte und Schlüssel einsammeln', 'facility', 0], ['Abschied im Team', 'lead', 0],
            ['Personalakte archivieren (Fristen)', 'hr', 14],
        ]);

        // --- Stellen & Bewerbungen ---
        $job = function (string $title, string $dept, string $city, ?string $mgr, string $status, array $extra = []) use ($cid, $depts, $locs, $ids, $users, $now) {
            $id = Db::insert('hr_jobs', $extra + [
                'company_id' => $cid, 'title' => $title, 'department_id' => $depts[$dept], 'location_id' => $locs[$city],
                'hiring_manager_id' => $mgr ? $ids[$mgr] : null, 'employment_type' => 'fulltime', 'remote_ok' => 0,
                'description' => "Du verstärkst unser Team in $city und arbeitest eng mit Kolleg:innen an mehreren Standorten zusammen.",
                'requirements' => "Abgeschlossene Ausbildung oder Studium\nErfahrung im Bereich $dept\nGute Deutsch- und Englischkenntnisse",
                'offer' => "30 Urlaubstage, flexible Arbeitszeiten, Jobrad, Weiterbildungsbudget\nOffene Teams und kurze Wege",
                'salary_min' => 45000, 'salary_max' => 60000, 'show_salary' => 1, 'headcount' => 1, 'status' => $status,
                'requested_by' => $users['lead@demo.test'], 'approved_by' => $status === 'open' ? $users['hrlead@demo.test'] : null,
                'approved_at' => $status === 'open' ? $now : null, 'published_at' => $status === 'open' ? gmdate('Y-m-d H:i:s', strtotime('-20 days')) : null,
                'created_at' => gmdate('Y-m-d H:i:s', strtotime('-25 days')), 'updated_at' => $now,
            ]);
            foreach ([['Fachliche Erfahrung', 3], ['Kommunikation', 2], ['Arbeitsweise & Organisation', 2], ['Sprachen', 1]] as [$n, $w]) {
                Db::insert('hr_job_criteria', ['job_id' => $id, 'name' => $n, 'weight' => $w]);
            }
            return $id;
        };
        $j1 = $job('Fachkraft für Lagerlogistik (m/w/d)', 'Logistik', 'Köln', 'loglead', 'open', ['headcount' => 2, 'salary_min' => 36000, 'salary_max' => 42000]);
        $j2 = $job('Account Manager Österreich (m/w/d)', 'Vertrieb', 'Wien', 'lead', 'open', ['salary_min' => 52000, 'salary_max' => 65000]);
        $j3 = $job('Data Engineer (m/w/d)', 'IT', 'Lissabon', 'itlead', 'open', ['remote_ok' => 1, 'salary_min' => 55000, 'salary_max' => 72000]);
        $job('Kundenberater:in Portugiesisch', 'Kundenservice', 'Lissabon', 'loglead', 'open', ['employment_type' => 'parttime', 'salary_min' => 24000, 'salary_max' => 28000]);
        $job('Sales Development Representative (m/w/d)', 'Vertrieb', 'München', 'lead', 'pending', ['budget_note' => 'Ersatz für Abgang Q1, im Budget 2027 eingeplant']);
        $job('Werkstudent:in Marketing', 'Marketing', 'Berlin', null, 'draft', ['employment_type' => 'working_student', 'salary_min' => null, 'salary_max' => null]);

        $people = [
            [$j1, 'Maximilian', 'Graf', 'Köln', 'new', 'career_page'], [$j1, 'Aleksandra', 'Wiśniewska', 'Leverkusen', 'screening', 'job_board'],
            [$j1, 'Tobias', 'Kern', 'Bonn', 'interview', 'referral'], [$j1, 'Hakan', 'Demir', 'Köln', 'offer', 'career_page'],
            [$j1, 'Sabine', 'Ott', 'Düsseldorf', 'rejected', 'job_board'], [$j2, 'Lukas', 'Huber', 'Wien', 'interview', 'linkedin'],
            [$j2, 'Anna', 'Gruber', 'Graz', 'screening', 'career_page'], [$j2, 'Stefan', 'Mayr', 'Linz', 'new', 'agency'],
            [$j3, 'Inês', 'Carvalho', 'Porto', 'interview', 'linkedin'], [$j3, 'João', 'Martins', 'Lissabon', 'new', 'career_page'],
            [$j3, 'Priya', 'Nair', 'Bengaluru', 'screening', 'referral'], [null, 'Felix', 'Brenner', 'Berlin', 'new', 'career_page'],
        ];
        $apps = [];
        foreach ($people as $k => [$jobId, $first, $last, $city, $stage, $src]) {
            $cand = Db::insert('hr_candidates', ['company_id' => $cid, 'first_name' => $first, 'last_name' => $last,
                'email' => mb_strtolower(self::ascii($first) . '.' . self::ascii($last)) . '@example.org', 'city' => $city,
                'talent_pool_until' => $k % 3 === 0 ? $day(700) : null, 'created_at' => gmdate('Y-m-d H:i:s', strtotime('-' . (18 - $k) . ' days'))]);
            $appId = Db::insert('hr_applications', ['company_id' => $cid, 'job_id' => $jobId, 'candidate_id' => $cand, 'stage' => $stage, 'source' => $src,
                'message' => "Guten Tag,\nich bewerbe mich mit großem Interesse. Meine Erfahrung passt gut zu Ihren Anforderungen.\nViele Grüße\n$first $last",
                'available_from' => $day(30 + $k * 3), 'salary_expectation' => 40000 + $k * 2500, 'status_token' => bin2hex(random_bytes(24)),
                'decided_at' => $stage === 'rejected' ? $now : null, 'delete_after' => $stage === 'rejected' ? $day(180) : null,
                'rejection_reason' => $stage === 'rejected' ? 'Staplerschein fehlt (Muss-Kriterium)' : null,
                'created_at' => gmdate('Y-m-d H:i:s', strtotime('-' . (18 - $k) . ' days')), 'updated_at' => $now]);
            $apps[$k] = $appId;
            Files::storeContent($pdf("Lebenslauf $first $last (Demo)"), "Lebenslauf_{$last}.pdf", ['company_id' => $cid, 'owner_type' => 'application',
                'owner_id' => $appId, 'category' => 'application', 'title' => 'Lebenslauf']);
            Db::insert('hr_audit_log', ['company_id' => $cid, 'user_id' => null, 'action' => 'application.received', 'entity' => 'application', 'entity_id' => $appId, 'details' => null, 'created_at' => $now]);
            if (in_array($stage, ['interview', 'offer', 'rejected'], true) && $jobId) {
                foreach (Db::all('SELECT id, weight FROM hr_job_criteria WHERE job_id = ?', [$jobId]) as $c) {
                    foreach ([$users['hr@demo.test'], $users['lead@demo.test']] as $rater) {
                        Db::insert('hr_application_ratings', ['application_id' => $appId, 'user_id' => $rater, 'criterion_id' => $c['id'],
                            'score' => $stage === 'rejected' ? mt_rand(1, 3) : mt_rand(3, 5), 'created_at' => $now]);
                    }
                }
            }
            if ($stage === 'interview') {
                Db::insert('hr_interviews', ['application_id' => $appId, 'starts_at' => gmdate('Y-m-d 09:00:00', strtotime('+' . (2 + $k % 4) . ' days')),
                    'duration_min' => 60, 'place' => $k % 2 ? 'Videocall (Link folgt)' : 'Besprechungsraum 2', 'interviewers' => 'Fachbereich + HR',
                    'status' => 'planned', 'created_by' => $users['hr@demo.test'], 'created_at' => $now]);
            }
        }
        Db::insert('hr_application_notes', ['application_id' => $apps[3], 'user_id' => $users['hr@demo.test'], 'body' => 'Sehr gutes Gespräch, Staplerschein liegt vor. Angebot mit 39 T€ vorbereitet.', 'created_at' => $now]);
        Db::insert('hr_application_notes', ['application_id' => $apps[5], 'user_id' => $users['lead@demo.test'], 'body' => 'Kennt den österreichischen Markt gut, bitte zweites Gespräch mit Emily.', 'created_at' => $now]);

        // Eine bereits eingestellte Person im Onboarding (über den normalen Weg)
        $hiredCand = Db::insert('hr_candidates', ['company_id' => $cid, 'first_name' => 'Jonas', 'last_name' => 'Vogel', 'email' => 'jonas.vogel@example.org', 'city' => 'Köln', 'created_at' => $now]);
        $hiredApp = Db::insert('hr_applications', ['company_id' => $cid, 'job_id' => $j1, 'candidate_id' => $hiredCand, 'stage' => 'offer', 'source' => 'referral',
            'available_from' => $day(9), 'status_token' => bin2hex(random_bytes(24)), 'created_at' => gmdate('Y-m-d H:i:s', strtotime('-34 days')), 'updated_at' => $now]);
        $newEmp = Recruiting::hire($hiredApp, ['start_date' => $day(9), 'buddy_id' => $ids['p4'] ?? null], $hr);
        $proc = (int)Db::value('SELECT id FROM hr_processes WHERE employee_id = ?', [$newEmp]);
        foreach (Db::all("SELECT id FROM hr_process_tasks WHERE process_id = ? AND due_date < ?", [$proc, $day(0)]) as $k => $t) {
            if ($k % 4 !== 3) { // einige erledigt, eine überfällig
                Db::update('hr_process_tasks', ['done_at' => $now, 'done_by' => $users['hr@demo.test']], ['id' => $t['id']]);
            }
        }
        Employees::setField($newEmp, 'emergency_contact', 'Mara Vogel · +49 171 0000000');

        // Offboarding: Austritt in drei Wochen
        if (isset($ids['p8'])) {
            Onboarding::start($ids['p8'], 'offboarding', $off, $day(21), null, $hr);
        }
        // Ehemalige (für Fluktuation)
        foreach ([['Ralf', 'Köhler', 'Logistik', 'Köln', -40], ['Elena', 'Popescu', 'Kundenservice', 'Lissabon', -95], ['Daniel', 'Weiß', 'Vertrieb', 'München', -200]] as [$f, $l, $d, $c, $off2]) {
            Db::insert('hr_employees', ['company_id' => $cid, 'first_name' => $f, 'last_name' => $l, 'department_id' => $depts[$d], 'location_id' => $locs[$c],
                'entry_date' => '2019-04-01', 'exit_date' => $day($off2), 'status' => 'left', 'city_consent' => 0, 'created_at' => $now, 'updated_at' => $now]);
        }

        // --- Dokumentvorlagen ---
        foreach ([
            ['Arbeitsbescheinigung', 'certificate', "# Arbeitsbescheinigung\n\n{{firma.name}}, {{heute}}\n\nHiermit bestätigen wir, dass **{{mitarbeiter.anrede_name}}**, geboren am {{mitarbeiter.geburtsdatum}}, seit dem {{mitarbeiter.eintritt}} in unserem Unternehmen als {{mitarbeiter.position}} beschäftigt ist.\n\nDas Arbeitsverhältnis ist {{vertrag.ende}}. Die regelmäßige wöchentliche Arbeitszeit beträgt {{vertrag.wochenstunden}} Stunden ({{vertrag.modell}}).\n\nDiese Bescheinigung wird auf Wunsch zur Vorlage bei Behörden ausgestellt.\n\n\n{{absender.name}}\nPersonalabteilung"],
            ['Bestätigung Änderung Wochenarbeitszeit', 'contract', "# Änderung Ihrer Arbeitszeit\n\n{{firma.name}}, {{heute}}\n\nLiebe:r {{mitarbeiter.vorname}} {{mitarbeiter.nachname}},\n\nwir bestätigen die Änderung Ihrer regelmäßigen wöchentlichen Arbeitszeit auf **{{vertrag.wochenstunden}} Stunden**. Ihr Urlaubsanspruch beträgt {{vertrag.urlaubstage}} Tage pro Jahr.\n\nAlle übrigen Bestimmungen Ihres Arbeitsvertrags bleiben unverändert.\n\nMit freundlichen Grüßen\n{{absender.name}}"],
            ['Einladung Exit-Gespräch', 'letter', "# Einladung zum Abschlussgespräch\n\nLiebe:r {{mitarbeiter.vorname}},\n\nzum Ende Ihrer Tätigkeit am {{mitarbeiter.austritt}} möchten wir uns gern Zeit für ein offenes Abschlussgespräch nehmen. Ihr Feedback hilft uns, besser zu werden. Das Gespräch ist freiwillig.\n\nHerzliche Grüße\n{{absender.name}}"],
            ['Zwischenzeugnis (Entwurf)', 'reference', "# Zwischenzeugnis\n\n{{mitarbeiter.anrede_name}}, geboren am {{mitarbeiter.geburtsdatum}}, ist seit dem {{mitarbeiter.eintritt}} als {{mitarbeiter.position}} in der Abteilung {{mitarbeiter.abteilung}} am Standort {{mitarbeiter.stadt}} für uns tätig.\n\n[Aufgabenbeschreibung ergänzen]\n\n[Leistungs- und Verhaltensbeurteilung ergänzen]\n\nDieses Zwischenzeugnis wird auf Wunsch von {{mitarbeiter.vorname}} {{mitarbeiter.nachname}} ausgestellt.\n\n{{mitarbeiter.stadt}}, {{heute}}\n\n{{absender.name}}"],
        ] as [$name, $cat, $body]) {
            Db::insert('hr_document_templates', ['company_id' => $cid, 'name' => $name, 'category' => $cat, 'body' => $body, 'updated_by' => $users['hr@demo.test'], 'updated_at' => $now]);
        }

        // --- Dokumente in Personalakten ---
        foreach (['Oktober', 'November'] as $m) {
            Files::storeContent($pdf("Gehaltsabrechnung $m 2026 (Demo)"), "Gehaltsabrechnung_$m.pdf", ['company_id' => $cid, 'owner_type' => 'employee', 'owner_id' => $ids['ma'],
                'category' => 'payslip', 'title' => "Gehaltsabrechnung $m 2026", 'visible_to_employee' => 1, 'uploaded_by' => $users['hrlead@demo.test']]);
        }
        Db::run("UPDATE hr_files SET read_at = ? WHERE owner_id = ? AND title LIKE '%Oktober%'", [$now, $ids['ma']]);
        Files::storeContent($pdf('Arbeitsvertrag Lisa Morgenstern (Demo)'), 'Arbeitsvertrag.pdf', ['company_id' => $cid, 'owner_type' => 'employee', 'owner_id' => $ids['ma'],
            'category' => 'contract', 'title' => 'Arbeitsvertrag', 'visible_to_employee' => 1, 'uploaded_by' => $users['hr@demo.test']]);

        // --- Richtlinien ---
        $pol = [];
        foreach ([
            ['Datenschutz im Arbeitsalltag', "Personenbezogene Daten verarbeiten wir nur, soweit es für die jeweilige Aufgabe nötig ist.\n\n1. Bildschirm sperren, wenn du den Platz verlässt.\n2. Keine Kundendaten in private Cloud-Dienste.\n3. Verdacht auf Datenpanne sofort an datenschutz@nordwind.example melden.\n\nFragen? Nils Petersen (Datenschutzbeauftragter) hilft gern.", 1],
            ['Homeoffice-Richtlinie', "Mobiles Arbeiten ist nach Absprache mit der Teamleitung bis zu drei Tage pro Woche möglich.\n\nBeim Einstempeln wählst du „Homeoffice“. Angezeigt wird dabei nur dein Heimatstandort, nie deine Adresse.\n\nArbeitsschutz: Bitte achte auf einen ergonomischen Arbeitsplatz.", 1],
            ['Reisekostenrichtlinie', "Dienstreisen werden vorab in Meridian HR beantragt und von der Teamleitung freigegeben.\n\nBahn vor Flug bei Strecken unter 600 km. Hotels bis 140 € pro Nacht.\n\nVerpflegungspauschalen nach den aktuellen steuerlichen Sätzen.", 0],
        ] as [$title, $body, $ack]) {
            $pol[] = Db::insert('hr_policies', ['company_id' => $cid, 'title' => $title, 'body' => $body, 'version' => 1, 'requires_ack' => $ack,
                'published_at' => gmdate('Y-m-d H:i:s', strtotime('-' . (count($pol) * 10 + 5) . ' days')), 'author_id' => $users['hr@demo.test']]);
        }
        foreach (array_slice(array_values($ids), 0, 30) as $k => $eid) {
            if ($eid !== $ids['ma']) {
                Db::insert('hr_policy_acks', ['policy_id' => $pol[0], 'version' => 1, 'employee_id' => $eid, 'acknowledged_at' => $now]);
            }
            if ($k % 2 === 0) {
                Db::insert('hr_policy_acks', ['policy_id' => $pol[1], 'version' => 1, 'employee_id' => $eid, 'acknowledged_at' => $now]);
            }
        }

        // --- Dienstreisen ---
        $trip = function (string $key, ?string $locCity, string $city, string $country, float $lat, float $lng, int $from, int $to, string $purpose, string $status, string $tr = 'train') use ($cid, $ids, $locs, $day, $now, $users) {
            Db::insert('hr_trips', ['company_id' => $cid, 'employee_id' => $ids[$key], 'destination_location_id' => $locCity ? $locs[$locCity] : null,
                'destination_city' => $city, 'destination_country' => $country, 'lat' => $lat, 'lng' => $lng, 'start_date' => $day($from), 'end_date' => $day($to),
                'purpose' => $purpose, 'transport' => $tr, 'estimated_cost' => 300 + abs($from) * 40, 'status' => $status,
                'decided_by' => $status === 'approved' ? $users['lead@demo.test'] : null, 'decided_at' => $status === 'approved' ? $now : null, 'created_at' => $now]);
        };
        $trip('us', null, 'Toronto', 'CA', 43.65, -79.38, -1, 2, 'Kundentermin Great Lakes Freight', 'approved', 'plane');
        $trip('sg', null, 'Tokio', 'JP', 35.68, 139.69, 0, 3, 'Messe Logistics Asia', 'approved', 'plane');
        $trip('pt', null, 'Madrid', 'ES', 40.42, -3.70, -2, 1, 'Partnerworkshop Iberia', 'approved', 'plane');
        $trip('ma', 'Wien', 'Wien', 'AT', 48.21, 16.37, 12, 14, 'Übergabe Key Accounts Österreich', 'pending');
        $trip('br_sales', null, 'Buenos Aires', 'AR', -34.60, -58.38, 8, 11, 'Rahmenvertrag LATAM', 'pending', 'plane');
        $trip('lead', 'Zürich', 'Zürich', 'CH', 47.38, 8.54, 20, 21, 'Quartalsgespräch Vertrieb Schweiz', 'approved');

        // --- Equipment ---
        $n = 0;
        foreach ($ids as $key => $eid) {
            if (!str_starts_with((string)$key, 'p') || $n++ < 40) {
                Db::insert('hr_assets', ['company_id' => $cid, 'type' => 'laptop', 'label' => $n % 3 ? 'ThinkPad T14' : 'MacBook Air 13″', 'serial_no' => sprintf('NW-LT-%04d', 100 + $n),
                    'employee_id' => $eid, 'issued_at' => '2025-0' . (1 + $n % 9) . '-15', 'created_at' => $now]);
                if ($n % 4 === 0) {
                    Db::insert('hr_assets', ['company_id' => $cid, 'type' => 'phone', 'label' => 'iPhone 15', 'serial_no' => sprintf('NW-PH-%04d', 100 + $n),
                        'employee_id' => $eid, 'issued_at' => '2025-06-01', 'created_at' => $now]);
                }
            }
        }
        foreach (['ThinkPad T14', 'ThinkPad T14', 'Monitor 27″', 'Zutrittskarte Reserve'] as $k => $label) {
            Db::insert('hr_assets', ['company_id' => $cid, 'type' => str_starts_with($label, 'Monitor') ? 'monitor' : (str_starts_with($label, 'Zutritt') ? 'card' : 'laptop'),
                'label' => $label, 'serial_no' => sprintf('NW-ST-%03d', $k + 1), 'note' => 'Lager IT Hamburg', 'created_at' => $now]);
        }

        // --- Qualifikationen ---
        foreach ([['loglead', 'Staplerschein', 'license', $day(25)], ['loglead', 'Ersthelfer:in', 'training', $day(400)], ['br', 'Gefahrgutbeauftragte', 'certificate', $day(-5)],
                  ['sg', 'Employment Pass Singapur', 'permit', $day(45)], ['itlead', 'ITIL Foundation', 'certificate', null], ['ma', 'Englisch C1', 'skill', null]] as [$key, $name, $kind, $until]) {
            Db::insert('hr_qualifications', ['employee_id' => $ids[$key], 'kind' => $kind, 'name' => $name, 'valid_until' => $until, 'created_by' => $users['hr@demo.test'], 'created_at' => $now]);
        }

        // --- Zeitbuchungen der letzten vier Wochen (für Auswertungen) ---
        $empIds = array_map('intval', array_column(Db::all("SELECT id FROM hr_employees WHERE company_id = ? AND status = 'active' AND id <> ?", [$cid, $ids['ma']]), 'id'));
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        foreach ($empIds as $k => $eid) {
            $long = $k % 9 === 0; // einige Vielarbeitende
            for ($d = 28; $d >= 1; $d--) {
                $ts = strtotime("-$d days");
                if ((int)gmdate('N', $ts) > 5 || mt_rand(1, 100) <= 6) {
                    continue;
                }
                $start = gmdate('Y-m-d', $ts) . sprintf(' %02d:%02d:00', 6 + mt_rand(0, 2), mt_rand(0, 59));
                $minutes = ($long ? mt_rand(560, 640) : mt_rand(440, 530)) + 30;
                $end = gmdate('Y-m-d H:i:s', strtotime($start) + $minutes * 60);
                $tid = Db::insert('hr_time_entries', ['employee_id' => $eid, 'started_at' => $start, 'ended_at' => $end, 'work_place' => mt_rand(1, 3) === 1 ? 'home' : 'office',
                    'source' => 'web', 'created_at' => $start]);
                $bs = gmdate('Y-m-d H:i:s', strtotime($start) + 240 * 60);
                Db::insert('hr_breaks', ['time_entry_id' => $tid, 'started_at' => $bs, 'ended_at' => gmdate('Y-m-d H:i:s', strtotime($bs) + ($long ? 45 : 30) * 60)]);
            }
        }
        $pdo->commit();

        // --- Vergangene Krankmeldungen (für die aggregierte Quote) ---
        $sick = (int)Db::value("SELECT id FROM hr_absence_types WHERE company_id = ? AND code = 'sick'", [$cid]);
        foreach (array_slice(array_values($ids), 10, 14) as $k => $eid) {
            $s = $day(-10 - $k * 5);
            $e = $day(-10 - $k * 5 + 1 + $k % 3);
            Db::insert('hr_absences', ['employee_id' => $eid, 'type_id' => $sick, 'start_date' => $s, 'end_date' => $e, 'half_day' => 0,
                'days' => VacationCalculator::workingDays($s, $e), 'status' => 'reported', 'created_at' => $now]);
        }
    }

    /** Demo-Daten für Performance & Feedback und Spesen. */
    private static function phase3(int $cid, array $ids, array $users): void
    {
        $now = now();
        Defaults::install($cid, false);
        Defaults::reviewTemplates($cid);
        $tpl = Db::one('SELECT * FROM hr_review_templates WHERE company_id = ? ORDER BY id LIMIT 1', [$cid]);
        $q = Performance::questions($tpl['questions']);
        $keys = array_values(array_filter(array_map(fn($x) => $x['key'] ?? null, $q)));
        // Lisa: Jahresgespräch in Vorbereitung, sie hat schon freigegeben
        $selfAns = [];
        foreach ($keys as $i => $k) {
            $selfAns[$k] = ['Der Rahmenvertrag mit Alpenmilch und die Übernahme von drei Key Accounts.', 'Die Umstellung auf das neue CRM hat viel Zeit gekostet.',
                'Sehr gut, wir helfen uns gegenseitig.', 'Zwei von drei Zielen erreicht.', 'Markteintritt Österreich begleiten.', 'Verhandlungsführung auf Englisch.',
                'Regelmäßige 1:1s alle zwei Wochen.', 'Gut, im Herbst war es etwas viel.'][$i] ?? '';
        }
        $r1 = Db::insert('hr_reviews', ['company_id' => $cid, 'employee_id' => $ids['ma'], 'manager_id' => $ids['lead'], 'template_id' => $tpl['id'], 'title' => 'Jahresgespräch 2026',
            'scheduled_at' => gmdate('Y-m-d 09:00:00', strtotime('+6 days')), 'status' => 'preparation', 'questions' => $tpl['questions'],
            'self_answers' => json_encode($selfAns, JSON_UNESCAPED_UNICODE), 'self_shared_at' => $now, 'created_by' => $users['lead@demo.test'], 'created_at' => $now]);
        // Abgeschlossenes Gespräch im Vorjahr
        Db::insert('hr_reviews', ['company_id' => $cid, 'employee_id' => $ids['ma'], 'manager_id' => $ids['lead'], 'template_id' => $tpl['id'], 'title' => 'Jahresgespräch 2025',
            'scheduled_at' => '2025-12-04 09:00:00', 'status' => 'acknowledged', 'questions' => $tpl['questions'], 'self_answers' => json_encode($selfAns, JSON_UNESCAPED_UNICODE),
            'manager_answers' => json_encode(array_map(fn($v) => 'Sehe ich ähnlich. ' . $v, $selfAns), JSON_UNESCAPED_UNICODE), 'self_shared_at' => '2025-12-01 10:00:00',
            'manager_shared_at' => '2025-12-02 10:00:00', 'agreements' => "Weiterbildung Verhandlungsführung (Budget 1.200 €)\nÜbernahme Key Account Alpenmilch ab Q1",
            'completed_at' => '2025-12-04 11:00:00', 'acknowledged_at' => '2025-12-05 08:00:00', 'created_by' => $users['lead@demo.test'], 'created_at' => '2025-11-20 10:00:00']);
        // Ziele
        $g1 = Db::insert('hr_goals', ['company_id' => $cid, 'employee_id' => $ids['ma'], 'title' => 'Markteintritt Österreich unterstützen', 'description' => 'Gemeinsam mit dem Büro Wien die ersten Kunden gewinnen.',
            'period' => gmdate('Y') . '-H2', 'progress' => 0, 'status' => 'active', 'created_by' => $users['lead@demo.test'], 'created_at' => $now, 'updated_at' => $now]);
        foreach ([['Neue Kunden in Österreich', 5, 3, 'Kunden'], ['Angebotsvolumen', 400, 260, 'T€']] as [$t, $target, $cur, $unit]) {
            Db::insert('hr_key_results', ['goal_id' => $g1, 'title' => $t, 'target' => $target, 'current_value' => $cur, 'unit' => $unit]);
        }
        Performance::recalcGoal($g1);
        Db::insert('hr_goals', ['company_id' => $cid, 'employee_id' => $ids['ma'], 'title' => 'CRM-Daten bereinigen', 'period' => gmdate('Y') . '-H2', 'progress' => 80,
            'status' => 'active', 'created_by' => $users['ma@demo.test'], 'created_at' => $now, 'updated_at' => $now]);
        Db::insert('hr_goals', ['company_id' => $cid, 'employee_id' => $ids['pt'], 'title' => 'Partnernetz Iberia aufbauen', 'period' => gmdate('Y') . '-H2', 'progress' => 45,
            'status' => 'active', 'created_by' => $users['lead@demo.test'], 'created_at' => $now, 'updated_at' => $now]);
        // 1:1
        Db::insert('hr_one_on_ones', ['company_id' => $cid, 'employee_id' => $ids['ma'], 'manager_id' => $ids['lead'], 'meeting_date' => gmdate('Y-m-d', strtotime('-9 days')),
            'shared_notes' => "Stand Österreich besprochen.\nCRM-Bereinigung läuft gut.", 'action_items' => "Tobias: Kontakt zu Emily herstellen\nLisa: Angebot Alpenmilch bis Freitag",
            'private_notes' => null, 'created_by' => $users['lead@demo.test'], 'created_at' => $now, 'updated_at' => $now]);
        // Kudos
        foreach ([['lead', 'ma', 'customer', 'Danke für den super Einsatz beim Alpenmilch-Termin – der Kunde war begeistert!'],
                  ['hr', 'admin', 'helpful', 'Robin hat in Rekordzeit alle Laptops für Lissabon eingerichtet. Danke!'],
                  ['ma', 'pt', 'teamwork', 'Marco, danke für die schnelle Hilfe mit den portugiesischen Vertragsunterlagen.'],
                  ['loglead', 'p1', 'quality', 'Die Inventur in Köln lief dank dir fehlerfrei.']] as $k => [$from, $to, $tag, $msg]) {
            if (isset($ids[$from], $ids[$to])) {
                $kid = Db::insert('hr_kudos', ['company_id' => $cid, 'from_employee_id' => $ids[$from], 'to_employee_id' => $ids[$to], 'value_tag' => $tag, 'message' => $msg,
                    'created_at' => gmdate('Y-m-d H:i:s', time() - $k * 86400 * 2)]);
                foreach (array_slice(array_values($ids), 5 + $k, 3 + $k) as $eid) {
                    Db::insert('hr_kudos_reactions', ['kudos_id' => $kid, 'employee_id' => $eid]);
                }
            }
        }
        // Spesen: Marco (Madrid, läuft) als eingereicht, Emily (Toronto) als Entwurf
        $tripPt = Db::one("SELECT * FROM hr_trips WHERE employee_id = ? AND status = 'approved' ORDER BY id LIMIT 1", [$ids['pt']]);
        if ($tripPt) {
            $emp = Db::one('SELECT * FROM hr_employees WHERE id = ?', [$ids['pt']]);
            $rid = Expenses::create($emp, (int)$tripPt['id'], '', ['id' => $users['lead@demo.test'], 'company_id' => $cid]);
            foreach ([['transport', 'Flug Lissabon–Madrid', 189.40], ['hotel', 'Hotel Gran Vía, 2 Nächte', 236.00], ['transport', 'Taxi Flughafen', 32.50]] as [$cat, $desc, $amt]) {
                Db::insert('hr_expense_items', ['report_id' => $rid, 'expense_date' => $tripPt['start_date'], 'category' => $cat, 'description' => $desc, 'amount' => $amt, 'created_at' => $now]);
            }
            Db::run('UPDATE hr_expense_days SET breakfast = 1 WHERE report_id = ? AND kind = ?', [$rid, 'full']);
            Expenses::recalc($rid);
            Db::update('hr_expense_reports', ['status' => 'submitted', 'submitted_at' => $now], ['id' => $rid]);
        }
    }

    private static function ascii(string $s): string
    {
        return strtr($s, ['ś' => 's', 'ê' => 'e', 'ç' => 'c', 'â' => 'a', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'ı' => 'i', 'á' => 'a', 'é' => 'e', 'ó' => 'o', 'ã' => 'a', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue']);
    }
}
