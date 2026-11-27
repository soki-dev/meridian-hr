<?php
declare(strict_types=1);

/**
 * Minimaler Testlauf ohne Abhängigkeiten:  php tests/run.php
 * Nutzt eine frische SQLite-Datenbank im Speicher mit der Demo-Firma.
 */

use Meridian\Core\Auth;
use Meridian\Core\Crypto;
use Meridian\Core\Db;
use Meridian\Core\Settings;
use Meridian\Domain\Absences;
use Meridian\Domain\Cities;
use Meridian\Domain\DemoSeeder;
use Meridian\Domain\Employees;
use Meridian\Domain\Globe;
use Meridian\Domain\Holidays;
use Meridian\Domain\Inbox;
use Meridian\Domain\Permissions;
use Meridian\Domain\Retention;
use Meridian\Domain\Team;
use Meridian\Domain\TimeClock;
use Meridian\Domain\VacationCalculator;
use Meridian\Domain\WorkTimeRules;
use Meridian\Domain\Recruiting;
use Meridian\Domain\Onboarding;
use Meridian\Domain\Files;
use Meridian\Domain\Trips;
use Meridian\Domain\DocumentTemplates;
use Meridian\Domain\Reports;

require dirname(__DIR__) . '/src/bootstrap.php';

$tests = [];
$test = function (string $name, callable $fn) use (&$tests) { $tests[$name] = $fn; };
function check(bool $cond, string $msg = 'Bedingung nicht erfüllt'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}
function same(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg ? "$msg: " : '') . 'erwartet ' . var_export($expected, true) . ', erhalten ' . var_export($actual, true));
    }
}
function throwsDomain(callable $fn, string $code): void
{
    try {
        $fn();
    } catch (DomainException $e) {
        same($code, $e->getMessage(), 'Fehlercode');
        return;
    }
    throw new RuntimeException("DomainException '$code' erwartet");
}

Files::$dirOverride = sys_get_temp_dir() . '/meridian-test-' . getmypid();
register_shutdown_function(fn() => array_map('unlink', glob(Files::$dirOverride . '/*') ?: []) && @rmdir(Files::$dirOverride));
meridian_boot(['app_key' => Crypto::generateKey(), 'db' => ['driver' => 'sqlite', 'path' => ':memory:']]);
Db::migrateAll(MERIDIAN_ROOT . '/database/migrations');
$demo = DemoSeeder::run();
$userBy = fn(string $email) => Db::one('SELECT u.id, u.company_id, u.employee_id, u.email, u.role, u.locale, e.first_name, e.last_name, e.location_id, e.department_id, e.manager_id
    FROM hr_users u LEFT JOIN hr_employees e ON e.id = u.employee_id WHERE u.email = ?', [$email]);
$empOf = fn(array $u) => Db::one('SELECT * FROM hr_employees WHERE id = ?', [$u['employee_id']]);

// ---------- Fachlogik ----------
$test('Ostersonntag', function () {
    same('2026-04-05', Holidays::easterSunday(2026)->format('Y-m-d'));
    same('2027-03-28', Holidays::easterSunday(2027)->format('Y-m-d'));
    same('2024-03-31', Holidays::easterSunday(2024)->format('Y-m-d'));
});
$test('Feiertage je Bundesland', function () {
    check(Holidays::isHoliday('2026-03-08', 'DE', 'BE'), 'Frauentag Berlin');
    check(!Holidays::isHoliday('2026-03-08', 'DE', 'BY'), 'kein Frauentag Bayern');
    check(Holidays::isHoliday('2026-06-04', 'DE', 'BY'), 'Fronleichnam Bayern');
    check(Holidays::isHoliday('2026-11-18', 'DE', 'SN'), 'Buß- und Bettag Sachsen');
    check(Holidays::isHoliday('2026-10-03', 'DE'), 'Einheit bundesweit');
});
$test('Urlaubstage ohne Wochenende und Feiertage', function () {
    same(3.0, VacationCalculator::workingDays('2026-04-02', '2026-04-08', 'DE', 'BE'), 'Ostern 2026'); // Do, (Karfreitag), (Ostermontag), Di, Mi
    same(5.0, VacationCalculator::workingDays('2026-11-23', '2026-11-29'));
    same(0.5, VacationCalculator::workingDays('2026-11-24', '2026-11-24', 'DE', null, true));
    same(0.0, VacationCalculator::workingDays('2026-11-28', '2026-11-29'));
});
$test('Anteiliger Urlaubsanspruch', function () {
    same(12, VacationCalculator::monthsEmployed('2020-01-01', null, 2026));
    same(6, VacationCalculator::monthsEmployed('2026-07-01', null, 2026));
    same(5, VacationCalculator::monthsEmployed('2026-07-15', null, 2026));
});
$test('ArbZG: Pausen, Höchstarbeitszeit, Ruhezeit', function () {
    $h = 3600;
    $r = WorkTimeRules::evaluateDay([['start' => 0, 'end' => 7 * $h, 'breaks' => 0]]);
    same(['arbzg.break'], array_column($r['warnings'], 'code'), '7 h ohne Pause');
    $r = WorkTimeRules::evaluateDay([['start' => 0, 'end' => 9 * $h, 'breaks' => 30]]);
    same([], $r['warnings'], '8,5 h mit 30 min');
    $r = WorkTimeRules::evaluateDay([['start' => 0, 'end' => 10 * $h, 'breaks' => 30]]);
    same(['arbzg.break'], array_column($r['warnings'], 'code'), '9,5 h braucht 45 min');
    $r = WorkTimeRules::evaluateDay([['start' => 0, 'end' => 11 * $h, 'breaks' => 45]]);
    same(['arbzg.max_daily'], array_column($r['warnings'], 'code'));
    $r = WorkTimeRules::evaluateDay([['start' => 0, 'end' => 4 * $h, 'breaks' => 0], ['start' => 4.5 * $h, 'end' => 8 * $h, 'breaks' => 0]]);
    same([], $r['warnings'], 'Lücke zählt als Pause');
    $r = WorkTimeRules::evaluateDay([['start' => 20 * $h, 'end' => 24 * $h, 'breaks' => 0]], 12 * $h);
    same(['arbzg.rest'], array_column($r['warnings'], 'code'), '8 h Ruhezeit');
});
$test('Verschlüsselung', function () {
    $c = Crypto::encrypt('DE89 3704 0044 0532 0130 00');
    check(!str_contains($c, '3704'), 'Klartext im Chiffrat');
    same('DE89 3704 0044 0532 0130 00', Crypto::decrypt($c));
    same(null, Crypto::decrypt('v1:' . base64_encode(random_bytes(40))), 'Manipulation erkannt');
    $raw = Db::value("SELECT value_enc FROM hr_employee_fields WHERE field_key = 'iban' LIMIT 1");
    check(str_starts_with((string)$raw, 'v1:') && !str_contains((string)$raw, 'DE89'), 'IBAN verschlüsselt in der DB');
});
$test('Stadt-Rundung', function () {
    same('München', Cities::nearest(48.2, 11.6)['city']);
    same(null, Cities::nearest(0.0, -30.0), 'mitten im Atlantik');
});

// ---------- Rechte & Sichtbarkeit ----------
$test('Rollenrechte', function () {
    check(Permissions::can('hr_lead', 'employees.sensitive'));
    check(!Permissions::can('hr', 'employees.sensitive'), 'HR ohne Gehalt/Bank');
    check(!Permissions::can('admin', 'employees.view_all'), 'IT sieht keine Personalakten');
    check(!Permissions::can('lead', 'absences.see_type'), 'Teamleitung sieht keinen Grund');
});
$test('Teamleitung sieht nur ihr Team', function () use ($userBy) {
    $lead = $userBy('lead@demo.test');
    $ma = $userBy('ma@demo.test');
    $hrEmp = (int)$userBy('hr@demo.test')['employee_id'];
    check(Team::canSee($lead, (int)$ma['employee_id']), 'eigenes Team');
    check(!Team::canSee($lead, $hrEmp), 'fremdes Team');
    check(!Team::canSee($ma, (int)$lead['employee_id']), 'MA sieht Chef-Akte nicht');
    check(Team::canSee($ma, (int)$ma['employee_id']), 'eigene Akte');
});
$test('Geschützte Felder nach Rolle', function () use ($userBy) {
    $ma = $userBy('ma@demo.test');
    Auth::actAs($userBy('hr@demo.test'));
    $hr = Employees::fields((int)$ma['employee_id'], $userBy('hr@demo.test'));
    check(!array_key_exists('iban', $hr) && array_key_exists('emergency_contact', $hr), 'HR: Notfallkontakt ja, IBAN nein');
    Auth::actAs($userBy('hrlead@demo.test'));
    $before = (int)Db::value('SELECT COUNT(*) FROM hr_access_log WHERE employee_id = ?', [$ma['employee_id']]);
    $lead = Employees::fields((int)$ma['employee_id'], $userBy('hrlead@demo.test'));
    check(str_starts_with($lead['iban'], 'DE89'), 'HR-Leitung sieht IBAN');
    same($before + 1, (int)Db::value('SELECT COUNT(*) FROM hr_access_log WHERE employee_id = ?', [$ma['employee_id']]), 'Zugriff protokolliert');
    same([], Employees::fields((int)$ma['employee_id'], $userBy('lead@demo.test')), 'Teamleitung: keine geschützten Felder');
});

// ---------- Stempeluhr & Globus ----------
$test('Ausgestempelt = unsichtbar, eingestempelt = sichtbar', function () use ($userBy, $empOf) {
    $ma = $userBy('ma@demo.test');
    $emp = $empOf($ma);
    $find = function (array $payload, int $id) {
        foreach ($payload['groups'] as $g) {
            foreach ($g['people'] as $p) {
                if ($p['id'] === $id) {
                    return $p + ['_group' => $g['key']];
                }
            }
        }
        return null;
    };
    $hr = $userBy('hr@demo.test');
    same(null, $find(Globe::payload($hr), (int)$emp['id']), 'vor dem Einstempeln');
    TimeClock::clockIn($emp, ['place' => 'home']);
    $p = $find(Globe::payload($hr), (int)$emp['id']);
    check($p !== null, 'nach dem Einstempeln sichtbar');
    same('home', $p['status']);
    same('loc:' . $emp['location_id'], $p['_group'], 'Homeoffice zeigt Heimatstandort, keine Privatadresse');
    throwsDomain(fn() => TimeClock::clockIn($emp, ['place' => 'office']), 'time.already_in');
    TimeClock::toggleBreak($emp);
    same('break', Db::value('SELECT status FROM hr_presence WHERE employee_id = ?', [$emp['id']]));
    TimeClock::toggleBreak($emp);
    TimeClock::clockOut($emp);
    same(null, $find(Globe::payload($hr), (int)$emp['id']), 'nach dem Ausstempeln');
    same(0, (int)Db::value('SELECT COUNT(*) FROM hr_presence WHERE employee_id = ?', [$emp['id']]), 'Anwesenheit gelöscht');
});
$test('Globus: Namen nur für Berechtigte', function () use ($userBy) {
    $names = fn(array $payload) => array_merge(...array_map(fn($g) => array_column($g['people'], 'id'), $payload['groups']) ?: [[]]);
    $total = fn(array $payload) => array_sum(array_column($payload['groups'], 'count'));
    $hrP = Globe::payload($userBy('hr@demo.test'));
    $maP = Globe::payload($userBy('gf@demo.test')); // Geschäftsführung: nur Zahlen
    $leadU = $userBy('lead@demo.test');
    $leadP = Globe::payload($leadU);
    check($total($hrP) > 10, 'Demo hat Anwesende');
    same($total($hrP), $total($maP), 'alle sehen dieselben Zahlen');
    same(count($names($hrP)), $total($hrP), 'HR sieht alle Namen');
    $gfOwn = (int)$userBy('gf@demo.test')['employee_id'];
    check(array_diff($names($maP), [$gfOwn]) === [], 'Geschäftsführung sieht keine fremden Namen');
    $team = Team::reports((int)$leadU['employee_id']);
    check(array_diff($names($leadP), array_merge($team, [(int)$leadU['employee_id']])) === [], 'Teamleitung nur eigenes Team');
    check($leadP['team'] !== null && $leadP['team']['total'] === count($team), 'Team-Zusammenfassung');
});
$test('Globus: Einstellung „Namen für alle“', function () use ($userBy) {
    $gf = $userBy('gf@demo.test');
    Settings::set((int)$gf['company_id'], 'globe.employees_see_names', '1');
    same('all', Globe::payload($gf)['names']);
    Settings::set((int)$gf['company_id'], 'globe.employees_see_names', '0');
    same('none', Globe::payload($gf)['names']);
});
$test('Stadt-Modus nur mit Einstellung und Einwilligung', function () use ($userBy, $empOf) {
    $ma = $userBy('ma@demo.test');
    $cid = (int)$ma['company_id'];
    $emp = $empOf($ma);
    $opts = ['place' => 'client', 'approx_lat' => 50.1, 'approx_lng' => 8.7];
    TimeClock::clockIn($emp, $opts);
    same(null, Db::value('SELECT city FROM hr_presence WHERE employee_id = ?', [$emp['id']]), 'ohne Einstellung');
    TimeClock::clockOut($emp);
    Settings::set($cid, 'globe.max_precision', 'city');
    TimeClock::clockIn($emp, $opts);
    same(null, Db::value('SELECT city FROM hr_presence WHERE employee_id = ?', [$emp['id']]), 'ohne Einwilligung');
    TimeClock::clockOut($emp);
    Db::update('hr_employees', ['city_consent' => 1], ['id' => $emp['id']]);
    TimeClock::clockIn($empOf($ma), $opts);
    $row = Db::one('SELECT city, lat, lng FROM hr_presence WHERE employee_id = ?', [$emp['id']]);
    same('Frankfurt am Main', $row['city'], 'auf Stadt gerundet');
    same(50.11, round((float)$row['lat'], 2), 'Stadtkoordinate, nicht Rohwert');
    TimeClock::clockOut($empOf($ma));
    Settings::set($cid, 'globe.max_precision', 'location');
    Db::update('hr_employees', ['city_consent' => 0], ['id' => $emp['id']]);
});

// ---------- Abwesenheiten & Freigaben ----------
$test('Urlaubsantrag und Freigabe durch Teamleitung', function () use ($userBy, $empOf) {
    $ma = $userBy('ma@demo.test');
    $lead = $userBy('lead@demo.test');
    $emp = $empOf($ma);
    $type = (int)Db::value("SELECT id FROM hr_absence_types WHERE code = 'vacation'");
    $year = (int)gmdate('Y') + 1;
    $id = Absences::request($emp, $type, "$year-03-09", "$year-03-13", false, 'Skiurlaub', null, $ma);
    same('pending', Db::value('SELECT status FROM hr_absences WHERE id = ?', [$id]));
    throwsDomain(fn() => Absences::request($emp, $type, "$year-03-12", "$year-03-16", false, '', null, $ma), 'absence.overlap');
    throwsDomain(fn() => Absences::decide($id, true, '', $ma), 'error.forbidden'); // nie selbst freigeben
    throwsDomain(fn() => Absences::decide($id, true, '', $userBy('gf@demo.test')), 'error.forbidden');
    check(in_array($id, array_map('intval', array_column(Inbox::absences($lead), 'id')), true), 'in der Inbox der Teamleitung');
    same('approved', Absences::decide($id, true, '', $lead));
    $days = (float)Db::value('SELECT days FROM hr_absences WHERE id = ?', [$id]);
    check($days >= 3.0, 'Arbeitstage berechnet');
    same($days, VacationCalculator::balance((int)$emp['id'], $year)['approved']);
});
$test('Zweistufige Freigabe', function () use ($userBy, $empOf) {
    $ma = $userBy('ma@demo.test');
    $cid = (int)$ma['company_id'];
    Settings::set($cid, 'absence.two_step', '1');
    $type = (int)Db::value("SELECT id FROM hr_absence_types WHERE code = 'flex'");
    $year = (int)gmdate('Y') + 1;
    $id = Absences::request($empOf($ma), $type, "$year-05-04", "$year-05-04", false, '', null, $ma);
    same('pending_hr', Absences::decide($id, true, '', $userBy('lead@demo.test')));
    throwsDomain(fn() => Absences::decide($id, true, '', $userBy('lead@demo.test')), 'error.forbidden');
    same('approved', Absences::decide($id, true, '', $userBy('hr@demo.test')));
    Settings::set($cid, 'absence.two_step', '0');
});
$test('Krankmeldung: ohne Freigabe, ohne Grund für Teamleitung', function () use ($userBy, $empOf) {
    $ma = $userBy('ma@demo.test');
    $lead = $userBy('lead@demo.test');
    $type = (int)Db::value("SELECT id FROM hr_absence_types WHERE code = 'sick'");
    $year = (int)gmdate('Y') + 1;
    $id = Absences::request($empOf($ma), $type, "$year-02-02", "$year-02-03", false, 'Grippe', null, $ma);
    $row = Db::one('SELECT a.*, t.name_de, t.name_en, t.sensitive FROM hr_absences a JOIN hr_absence_types t ON t.id = a.type_id WHERE a.id = ?', [$id]);
    same('reported', $row['status']);
    same(null, $row['note'], 'keine Diagnose gespeichert');
    same('Abwesend', Absences::label($row, $lead, 'de'));
    same('Krankheit', Absences::label($row, $userBy('hr@demo.test'), 'de'));
    same('Krankheit', Absences::label($row, $ma, 'de'), 'eigene Art sichtbar');
});
$test('Nicht genug Resturlaub', function () use ($userBy, $empOf) {
    $ma = $userBy('ma@demo.test');
    $type = (int)Db::value("SELECT id FROM hr_absence_types WHERE code = 'vacation'");
    $year = (int)gmdate('Y') + 1;
    throwsDomain(fn() => Absences::request($empOf($ma), $type, "$year-06-01", "$year-08-31", false, '', null, $ma), 'absence.not_enough');
});
$test('Zeitkorrektur wird mit Original protokolliert', function () use ($userBy) {
    $lead = $userBy('lead@demo.test');
    $c = Db::one("SELECT * FROM hr_time_corrections WHERE status = 'pending' LIMIT 1");
    check($c !== null, 'Demo-Korrektur vorhanden');
    check(Team::canApprove($lead, (int)$c['employee_id'], 'time'));
    $old = Db::value('SELECT ended_at FROM hr_time_entries WHERE id = ?', [$c['time_entry_id']]);
    TimeClock::applyCorrection($c, $lead);
    same($c['requested_end'], Db::value('SELECT ended_at FROM hr_time_entries WHERE id = ?', [$c['time_entry_id']]));
    $log = json_decode((string)Db::value("SELECT details FROM hr_audit_log WHERE action = 'time.corrected' ORDER BY id DESC LIMIT 1"), true);
    same($old, $log['old']['ended_at'], 'Originalwert im Audit-Log');
});
$test('Löschfristen', function () use ($userBy) {
    $cid = (int)$userBy('hr@demo.test')['company_id'];
    Db::insert('hr_audit_log', ['company_id' => $cid, 'action' => 'old', 'entity' => 'x', 'created_at' => '2000-01-01 00:00:00']);
    Db::insert('hr_presence', ['employee_id' => 999999, 'company_id' => $cid, 'status' => 'office', 'updated_at' => now()]);
    $r = Retention::run($cid);
    check($r['audit_log'] >= 1, 'altes Protokoll gelöscht');
    same(1, $r['stale_presence'], 'verwaiste Anwesenheit gelöscht');
});

// ---------- Phase 2 ----------
$test('Migrationen sind idempotent', function () {
    same([], Db::migrateAll(MERIDIAN_ROOT . '/database/migrations'));
});
$test('Stellenfreigabe mit Vier-Augen-Prinzip', function () use ($userBy) {
    $lead = $userBy('lead@demo.test');
    $hrlead = $userBy('hrlead@demo.test');
    $id = Recruiting::saveJob(null, ['title' => 'Testjob', 'location_id' => null], [['Erfahrung', 2]], $hrlead);
    same('pending', Recruiting::transitionJob($id, 'submit', $hrlead));
    throwsDomain(fn() => Recruiting::transitionJob($id, 'approve', $hrlead), 'job.no_self_approval');
    throwsDomain(fn() => Recruiting::transitionJob($id, 'approve', $lead), 'job.invalid_transition');
    same('open', Recruiting::transitionJob($id, 'approve', $userBy('gf@demo.test')));
});
$test('Bewerbung: Karriereseite bis Einstellung', function () use ($userBy) {
    $hr = $userBy('hr@demo.test');
    $lead = $userBy('lead@demo.test');
    $cid = (int)$hr['company_id'];
    $job = Db::one("SELECT * FROM hr_jobs WHERE company_id = ? AND hiring_manager_id = ? AND status = 'open' LIMIT 1", [$cid, $lead['employee_id']]);
    check($job !== null, 'offene Stelle der Teamleitung');
    $tmp = tempnam(sys_get_temp_dir(), 'cv');
    file_put_contents($tmp, "%PDF-1.4\n%%EOF\n");
    [$appId, $token] = Recruiting::apply($cid, (int)$job['id'], ['first_name' => 'Test', 'last_name' => 'Person', 'email' => 'TEST@example.org'],
        ['name' => 'cv.pdf', 'error' => UPLOAD_ERR_OK, '_path' => $tmp], false);
    check(strlen($token) === 48, 'Status-Token');
    same('test@example.org', Db::value('SELECT c.email FROM hr_candidates c JOIN hr_applications a ON a.candidate_id = c.id WHERE a.id = ?', [$appId]));
    same(1, count(Files::forOwner('application', $appId)), 'Lebenslauf gespeichert');
    check(Recruiting::canSeeApplication($lead, $appId), 'zuständige Führungskraft sieht Bewerbung');
    check(!Recruiting::canSeeApplication($userBy('gf@demo.test'), $appId), 'Geschäftsführung nicht pauschal');
    check(!Recruiting::canSeeApplication($userBy('ma@demo.test'), $appId), 'Mitarbeitende nicht');
    throwsDomain(fn() => Recruiting::moveStage($appId, 'rejected', $lead), 'error.forbidden'); // Absage nur HR
    Recruiting::moveStage($appId, 'interview', $lead);
    $crit = array_map('intval', array_column(Db::all('SELECT id FROM hr_job_criteria WHERE job_id = ?', [$job['id']]), 'id'));
    Recruiting::rate($appId, [$crit[0] => 5, $crit[1] => 3, 999999 => 5], $lead);
    same(2, (int)Db::value('SELECT COUNT(*) FROM hr_application_ratings WHERE application_id = ?', [$appId]), 'fremde Kriterien ignoriert');
    check(Recruiting::score($appId)['avg'] > 3, 'gewichteter Schnitt');
    throwsDomain(fn() => Recruiting::hire($appId, [], $lead), 'error.forbidden');
    $empId = Recruiting::hire($appId, ['start_date' => gmdate('Y-m-d', strtotime('+14 days'))], $hr);
    same('onboarding', Db::value('SELECT status FROM hr_employees WHERE id = ?', [$empId]));
    same((int)$lead['employee_id'], (int)Db::value('SELECT manager_id FROM hr_employees WHERE id = ?', [$empId]), 'Führungskraft übernommen');
    $proc = Db::one("SELECT * FROM hr_processes WHERE employee_id = ? AND kind = 'onboarding'", [$empId]);
    check($proc !== null && Onboarding::progress((int)$proc['id'])['total'] > 5, 'Onboarding mit Aufgaben gestartet');
    same(0, count(Files::forOwner('employee', $empId)), 'Bewerbungsunterlagen nicht in der Akte');
    same('closed', Db::value('SELECT status FROM hr_jobs WHERE id = ?', [$job['id']]), 'Stelle mit 1 Platz geschlossen');
    same('hired', Recruiting::publicStatus('hired'));
    same('closed', Recruiting::publicStatus('rejected'), 'Absagegrund nicht öffentlich');
});
$test('Bewerbungen werden nach Frist gelöscht, Talentpool bleibt', function () use ($userBy) {
    $cid = (int)$userBy('hr@demo.test')['company_id'];
    [$a1] = Recruiting::apply($cid, null, ['first_name' => 'Alt', 'last_name' => 'Eins', 'email' => 'a1@example.org'], null, false);
    [$a2] = Recruiting::apply($cid, null, ['first_name' => 'Pool', 'last_name' => 'Zwei', 'email' => 'a2@example.org'], null, true);
    Db::run("UPDATE hr_applications SET stage = 'rejected', delete_after = '2000-01-01' WHERE id IN (?, ?)", [$a1, $a2]);
    Recruiting::purge($cid);
    same(null, Db::value('SELECT id FROM hr_applications WHERE id = ?', [$a1]), 'abgelaufen gelöscht');
    same(0, (int)Db::value("SELECT COUNT(*) FROM hr_candidates WHERE email = 'a1@example.org'"), 'Kandidat gelöscht');
    check((bool)Db::value('SELECT id FROM hr_applications WHERE id = ?', [$a2]), 'Talentpool behalten');
});
$test('Dateien: Typprüfung und Sichtbarkeit', function () use ($userBy) {
    $ma = $userBy('ma@demo.test');
    throwsDomain(fn() => Files::storeContent("MZ\x90\x00 kein Dokument", 'virus.exe', ['company_id' => $ma['company_id'], 'owner_type' => 'employee', 'owner_id' => $ma['employee_id']]), 'file.type_not_allowed');
    $payslip = Db::one("SELECT * FROM hr_files WHERE owner_type = 'employee' AND owner_id = ? AND category = 'payslip' LIMIT 1", [$ma['employee_id']]);
    check(Files::canView($payslip, $ma), 'eigene Abrechnung');
    check(!Files::canView($payslip, $userBy('lead@demo.test')), 'Teamleitung sieht keine Abrechnung');
    check(Files::canView($payslip, $userBy('hrlead@demo.test')), 'HR-Leitung');
    check(!Files::canView($payslip, $userBy('admin@demo.test')), 'IT nicht');
    check(is_file(Files::dir() . '/' . $payslip['stored_name']), 'Datei liegt außerhalb des Webroots');
});
$test('Onboarding: Zuständigkeiten und Abschluss', function () use ($userBy) {
    $hr = $userBy('hr@demo.test');
    $ma = $userBy('ma@demo.test');
    $lead = $userBy('lead@demo.test');
    $tpl = (int)Db::insert('hr_checklist_templates', ['company_id' => $hr['company_id'], 'kind' => 'onboarding', 'name' => 'Mini']);
    foreach ([['Laptop', 'it'], ['Begrüßung', 'lead'], ['Unterweisung', 'employee']] as [$t, $r]) {
        Db::insert('hr_checklist_items', ['template_id' => $tpl, 'title' => $t, 'responsible' => $r, 'due_offset_days' => 0, 'sort' => 0]);
    }
    Db::update('hr_employees', ['status' => 'onboarding'], ['id' => $ma['employee_id']]);
    $pid = Onboarding::start((int)$ma['employee_id'], 'onboarding', $tpl, gmdate('Y-m-d'), null, $hr);
    throwsDomain(fn() => Onboarding::start((int)$ma['employee_id'], 'onboarding', $tpl, gmdate('Y-m-d'), null, $hr), 'process.already_open');
    $task = fn(string $r) => (int)Db::value('SELECT id FROM hr_process_tasks WHERE process_id = ? AND responsible = ?', [$pid, $r]);
    throwsDomain(fn() => Onboarding::toggle($task('lead'), $ma), 'error.forbidden');
    Onboarding::toggle($task('employee'), $ma);
    Onboarding::toggle($task('lead'), $lead);
    throwsDomain(fn() => Onboarding::toggle($task('it'), $lead), 'error.forbidden');
    Onboarding::toggle($task('it'), $userBy('admin@demo.test'));
    same('done', Db::value('SELECT status FROM hr_processes WHERE id = ?', [$pid]));
    same('active', Db::value('SELECT status FROM hr_employees WHERE id = ?', [$ma['employee_id']]), 'nach Onboarding aktiv');
});
$test('Offboarding legt Equipment-Rückgaben an', function () use ($userBy) {
    $hr = $userBy('hr@demo.test');
    $emp = (int)Db::value('SELECT employee_id FROM hr_assets WHERE employee_id IS NOT NULL AND employee_id NOT IN (SELECT employee_id FROM hr_processes WHERE status = \'open\') LIMIT 1');
    $pid = Onboarding::start($emp, 'offboarding', null, gmdate('Y-m-d', strtotime('+30 days')), null, $hr);
    $assets = (int)Db::value('SELECT COUNT(*) FROM hr_assets WHERE employee_id = ?', [$emp]);
    same($assets, (int)Db::value("SELECT COUNT(*) FROM hr_process_tasks WHERE process_id = ? AND title LIKE 'Rückgabe:%'", [$pid]));
    check((bool)Db::value('SELECT exit_date FROM hr_employees WHERE id = ?', [$emp]), 'Austrittsdatum gesetzt');
});
$test('Dienstreise: Antrag, Freigabe, Globus, Einstempeln', function () use ($userBy, $empOf) {
    $ma = $userBy('ma@demo.test');
    $lead = $userBy('lead@demo.test');
    $emp = $empOf($ma);
    throwsDomain(fn() => Trips::request($emp, ['city' => 'Atlantis', 'start_date' => gmdate('Y-m-d'), 'end_date' => gmdate('Y-m-d'), 'purpose' => 'x'], $ma), 'trip.unknown_destination');
    $id = Trips::request($emp, ['city' => 'paris', 'start_date' => gmdate('Y-m-d'), 'end_date' => gmdate('Y-m-d', strtotime('+1 day')), 'purpose' => 'Kunde'], $ma);
    throwsDomain(fn() => Trips::decide($id, true, '', $ma), 'error.forbidden');
    same('approved', Trips::decide($id, true, '', $lead));
    $p = Globe::payload($userBy('gf@demo.test'));
    $paris = array_values(array_filter($p['trips'], fn($t) => $t['city'] === 'Paris'));
    check($paris && $paris[0]['count'] >= 1, 'Bogen auf dem Globus');
    same([], $paris[0]['people'], 'Geschäftsführung ohne Namen');
    TimeClock::clockIn($emp, ['place' => 'travel']);
    same('Paris', Db::value('SELECT city FROM hr_presence WHERE employee_id = ?', [$emp['id']]), 'Reiseziel beim Einstempeln');
    TimeClock::clockOut($emp);
    Trips::cancel($id, $ma);
});
$test('Vorlagen maskieren Werte und markieren Lücken', function () {
    $html = DocumentTemplates::render("# Hallo {{mitarbeiter.vorname}}\n**{{fehlt.ganz}}** {{mitarbeiter.adresse}}", ['mitarbeiter.vorname' => '<script>x</script>', 'mitarbeiter.adresse' => '']);
    check(!str_contains($html, '<script>'), 'HTML maskiert');
    check(str_contains($html, '<h2>') && str_contains($html, '<strong>'), 'Formatierung');
    same(2, substr_count($html, '<mark>'), 'unbekannter und leerer Platzhalter markiert');
});
$test('Auswertungen blenden kleine Gruppen aus', function () use ($userBy) {
    $cid = (int)$userBy('hr@demo.test')['company_id'];
    Settings::set($cid, 'reports.min_group', '100');
    check(array_filter(Reports::sickness($cid), fn($r) => $r['rate'] !== null) === [], 'alles ausgeblendet bei hoher Mindestgröße');
    Settings::set($cid, 'reports.min_group', '2');
    check(array_filter(Reports::sickness($cid), fn($r) => $r['rate'] !== null) !== [], 'sonst sichtbar');
    Settings::set($cid, 'reports.min_group', '5');
    $m = Reports::movement($cid);
    check($m['exits'] >= 3, 'Austritte gezählt');
});

// ---------- Ausführen ----------
$failed = 0;
foreach ($tests as $name => $fn) {
    try {
        Auth::actAs(null);
        $fn();
        echo "  ✓ $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  ✗ $name\n      " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    }
}
printf("\n%d Tests, %d fehlgeschlagen\n", count($tests), $failed);
exit($failed ? 1 : 0);
