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
                'counts_vacation' => $vac, 'sensitive' => $sens, 'needs_approval' => $appr, 'color' => $color]);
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

        return ['company_id' => $cid, 'users' => $users, 'employees' => $ids];
    }

    private static function ascii(string $s): string
    {
        return strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'ı' => 'i', 'á' => 'a', 'é' => 'e', 'ó' => 'o', 'ã' => 'a', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue']);
    }
}
