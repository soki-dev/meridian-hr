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
ini_set('session.use_cookies', '0');
ini_set('session.save_path', sys_get_temp_dir());
session_start();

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
// Standard: SQLite im Speicher. Gegen MariaDB testen:
//   MERIDIAN_TEST_MYSQL="host:port:datenbank:benutzer:passwort" php tests/run.php   (die Datenbank wird geleert!)
$mysql = getenv('MERIDIAN_TEST_MYSQL');
if ($mysql) {
    [$h, $port, $name, $user, $pass] = explode(':', $mysql, 5);
    meridian_boot(['app_key' => Crypto::generateKey(), 'db' => ['driver' => 'mysql', 'host' => $h, 'port' => (int)$port, 'name' => $name, 'user' => $user, 'pass' => $pass]]);
    Db::pdo()->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (Db::pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
        Db::pdo()->exec("DROP TABLE `$tbl`");
    }
    echo "MariaDB/MySQL: " . Db::value('SELECT VERSION()') . "\n";
} else {
    meridian_boot(['app_key' => Crypto::generateKey(), 'db' => ['driver' => 'sqlite', 'path' => ':memory:']]);
}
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
    $row = Db::one('SELECT a.*, t.name_de, t.name_en, t.is_sensitive FROM hr_absences a JOIN hr_absence_types t ON t.id = a.type_id WHERE a.id = ?', [$id]);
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

// ---------- Phase 3 ----------
$test('TOTP nach RFC 6238', function () {
    $s = \Meridian\Core\Totp::base32Encode('12345678901234567890');
    same('287082', \Meridian\Core\Totp::code($s, 59));
    same('081804', \Meridian\Core\Totp::code($s, 1111111109));
    same('279037', \Meridian\Core\Totp::code($s, 2000000000));
    check(\Meridian\Core\Totp::verify($s, '287 082', 59) !== null, 'mit Leerzeichen');
    check(\Meridian\Core\Totp::verify($s, '287082', 59 + 120) === null, 'abgelaufen');
});
$test('Login mit zweitem Faktor, Wiederholungsschutz, Wiederherstellungscode', function () use ($userBy) {
    $u = $userBy('hrlead@demo.test');
    $secret = \Meridian\Core\Totp::newSecret();
    [$plain, $hashes] = \Meridian\Core\Totp::recoveryCodes();
    Db::update('hr_users', ['totp_secret' => Crypto::encrypt($secret), 'totp_enabled' => 1, 'recovery_codes' => json_encode($hashes)], ['id' => $u['id']]);
    Db::run('DELETE FROM hr_login_attempts');
    same('2fa', Auth::attempt('hrlead@demo.test', DemoSeeder::PASSWORD));
    same(null, $_SESSION['uid'] ?? null, 'noch nicht angemeldet');
    check(!Auth::attemptSecondFactor('000000') || \Meridian\Core\Totp::code($secret) === '000000', 'falscher Code');
    $code = \Meridian\Core\Totp::code($secret);
    check(Auth::attemptSecondFactor($code), 'richtiger Code');
    same((int)$u['id'], $_SESSION['uid'], 'angemeldet');
    Auth::logout();
    Auth::attempt('hrlead@demo.test', DemoSeeder::PASSWORD);
    check(!Auth::attemptSecondFactor($code), 'derselbe Code nicht zweimal');
    check(Auth::attemptSecondFactor($plain[0]), 'Wiederherstellungscode');
    Auth::logout();
    Auth::attempt('hrlead@demo.test', DemoSeeder::PASSWORD);
    check(!Auth::attemptSecondFactor($plain[0]), 'Wiederherstellungscode nur einmal');
    same(9, count(json_decode((string)Db::value('SELECT recovery_codes FROM hr_users WHERE id = ?', [$u['id']]), true)));
    Auth::logout();
    Db::update('hr_users', ['totp_secret' => null, 'totp_enabled' => 0, 'recovery_codes' => null], ['id' => $u['id']]);
    Db::run('DELETE FROM hr_login_attempts');
});
$test('Einmal-Links und Passwortregeln', function () use ($userBy) {
    $u = $userBy('ma@demo.test');
    $tok = \Meridian\Domain\Accounts::createToken((int)$u['id'], 'reset', 1);
    check(\Meridian\Domain\Accounts::findToken($tok, 'reset') !== null, 'gültig');
    same(null, \Meridian\Domain\Accounts::findToken($tok, 'invite'), 'falscher Zweck');
    same(null, \Meridian\Domain\Accounts::findToken(str_repeat('a', 64), 'reset'), 'unbekannt');
    same(64, strlen((string)Db::value('SELECT token_hash FROM hr_user_tokens ORDER BY id DESC LIMIT 1')), 'nur Hash gespeichert');
    check(!Db::value('SELECT 1 FROM hr_user_tokens WHERE token_hash = ?', [$tok]), 'kein Klartext in der DB');
    \Meridian\Domain\Accounts::setPassword((int)$u['id'], 'Neues-Passwort-123');
    same(null, \Meridian\Domain\Accounts::findToken($tok, 'reset'), 'nach Passwortwechsel ungültig');
    throwsDomain(fn() => \Meridian\Domain\Accounts::validatePassword((int)$u['company_id'], 'kurz'), 'password.too_short');
    throwsDomain(fn() => \Meridian\Domain\Accounts::validatePassword((int)$u['company_id'], 'lisa.morgenstern-2026', 'lisa.morgenstern@x.de'), 'password.too_weak');
    \Meridian\Domain\Accounts::validatePassword((int)$u['company_id'], 'Jans-Passwort-2026', 'jan@x.de');
    Db::update('hr_users', ['password_hash' => password_hash(DemoSeeder::PASSWORD, PASSWORD_DEFAULT)], ['id' => $u['id']]);
});
$test('Module abschalten sperrt Seiten', function () use ($userBy) {
    $cid = (int)$userBy('hr@demo.test')['company_id'];
    check(!\Meridian\Domain\Modules::blocks($cid, '/expenses'), 'an');
    Settings::set($cid, 'module.trips', '0');
    check(\Meridian\Domain\Modules::blocks($cid, '/trips/overview'), 'Reisen aus');
    check(\Meridian\Domain\Modules::blocks($cid, '/expenses/3'), 'Spesen hängen an Reisen');
    check(!\Meridian\Domain\Modules::blocks($cid, '/employees/3'), 'Grundfunktion bleibt');
    Settings::set($cid, 'module.trips', '1');
});
$test('Benachrichtigungen: richtige Empfänger, keine sensiblen Inhalte', function () use ($userBy, $empOf) {
    \Meridian\Core\Mailer::$capture = [];
    $ma = $userBy('ma@demo.test');
    $type = (int)Db::value("SELECT id FROM hr_absence_types WHERE code = 'sick'");
    $y = (int)gmdate('Y') + 2;
    Absences::request($empOf($ma), $type, "$y-01-12", "$y-01-13", false, 'Migräne', null, $ma);
    $mails = \Meridian\Core\Mailer::$capture;
    same(['lead@demo.test'], array_column($mails, 'to'), 'nur die Teamleitung');
    check(!str_contains($mails[0]['text'] . $mails[0]['html'], 'Migräne') && !str_contains($mails[0]['text'], 'Krank'), 'kein Grund in der Mail');
    \Meridian\Core\Mailer::$capture = [];
    $vac = (int)Db::value("SELECT id FROM hr_absence_types WHERE code = 'vacation'");
    $id = Absences::request($empOf($ma), $vac, "$y-02-02", "$y-02-03", false, '', null, $ma);
    same(['lead@demo.test'], array_column(\Meridian\Core\Mailer::$capture, 'to'), 'Freigabe an Teamleitung');
    \Meridian\Core\Mailer::$capture = [];
    Absences::decide($id, true, '', $userBy('lead@demo.test'));
    same('ma@demo.test', \Meridian\Core\Mailer::$capture[0]['to'], 'Ergebnis an die Person');
    check(str_contains(\Meridian\Core\Mailer::$capture[0]['subject'], 'genehmigt'), 'deutscher Betreff');
    Db::update('hr_users', ['locale' => 'en', 'notify_email' => 1], ['id' => $ma['id']]);
    \Meridian\Core\Mailer::$capture = [];
    \Meridian\Domain\Notify::employee((int)$ma['employee_id'], 'kudos', ['from' => 'Tobias'], '/kudos');
    same('Kudos from Tobias 🎉', \Meridian\Core\Mailer::$capture[0]['subject'], 'Sprache der Empfängerin');
    Db::update('hr_users', ['locale' => 'de', 'notify_email' => 0], ['id' => $ma['id']]);
    \Meridian\Core\Mailer::$capture = [];
    \Meridian\Domain\Notify::employee((int)$ma['employee_id'], 'kudos', ['from' => 'Tobias'], '/kudos');
    same([], \Meridian\Core\Mailer::$capture, 'abbestellt');
    \Meridian\Domain\Notify::user((int)$ma['id'], 'password_reset', [], '/x', true);
    same(1, count(\Meridian\Core\Mailer::$capture), 'Sicherheitsmails immer');
    Db::update('hr_users', ['notify_email' => 1], ['id' => $ma['id']]);
    \Meridian\Core\Mailer::$capture = [];
    [, $token] = Recruiting::apply((int)$ma['company_id'], null, ['first_name' => 'Ada', 'last_name' => 'L', 'email' => 'ada@example.org'], null, false);
    $toAda = array_values(array_filter(\Meridian\Core\Mailer::$capture, fn($m) => $m['to'] === 'ada@example.org'));
    check($toAda && str_contains($toAda[0]['text'], '/bewerbung/status?token=' . $token), 'Eingangsbestätigung mit Statuslink');
    \Meridian\Core\Mailer::$capture = null;
});
$test('Mitarbeitergespräch: Antworten erst nach Freigabe sichtbar', function () use ($userBy) {
    $lead = $userBy('lead@demo.test');
    $ma = $userBy('ma@demo.test');
    $id = \Meridian\Domain\Performance::createReview((int)$ma['employee_id'], null, 'Test', null, $lead);
    throwsDomain(fn() => \Meridian\Domain\Performance::createReview((int)$lead['employee_id'], null, 'x', null, $ma), 'error.forbidden');
    $r = Db::one('SELECT * FROM hr_reviews WHERE id = ?', [$id]);
    same('employee', \Meridian\Domain\Performance::reviewRole($r, $ma));
    same('manager', \Meridian\Domain\Performance::reviewRole($r, $lead));
    same(null, \Meridian\Domain\Performance::reviewRole($r, $userBy('hr@demo.test')), 'HR nicht während der Vorbereitung');
    same(null, \Meridian\Domain\Performance::reviewRole($r, $userBy('gf@demo.test')));
    $key = \Meridian\Domain\Performance::questions($r['questions'])[1]['key'];
    \Meridian\Domain\Performance::saveAnswers($id, [$key => 'Mein Entwurf'], false, $ma);
    $r = Db::one('SELECT * FROM hr_reviews WHERE id = ?', [$id]);
    same(null, $r['self_shared_at'], 'Entwurf nicht freigegeben');
    \Meridian\Domain\Performance::saveAnswers($id, [$key => 'Final'], true, $ma);
    throwsDomain(fn() => \Meridian\Domain\Performance::saveAnswers($id, [$key => 'Änderung'], false, $ma), 'review.already_shared');
    throwsDomain(fn() => \Meridian\Domain\Performance::complete($id, 'x', $ma), 'error.forbidden');
    \Meridian\Domain\Performance::complete($id, 'Weiterbildung', $lead);
    $r = Db::one('SELECT * FROM hr_reviews WHERE id = ?', [$id]);
    same('hr', \Meridian\Domain\Performance::reviewRole($r, $userBy('hr@demo.test')), 'HR sieht Protokoll');
    \Meridian\Domain\Performance::acknowledge($id, '', $ma);
    same('acknowledged', Db::value('SELECT status FROM hr_reviews WHERE id = ?', [$id]));
});
$test('1:1: private Notizen nur für die Verfasser', function () use ($userBy) {
    $lead = $userBy('lead@demo.test');
    $ma = $userBy('ma@demo.test');
    $json = \Meridian\Domain\Performance::withPrivateNote(null, $lead, 'nur für mich');
    $json = \Meridian\Domain\Performance::withPrivateNote($json, $ma, 'meins');
    check(!str_contains($json, 'nur für mich'), 'verschlüsselt');
    $row = ['private_notes' => $json];
    same('nur für mich', \Meridian\Domain\Performance::privateNote($row, $lead));
    same('meins', \Meridian\Domain\Performance::privateNote($row, $ma));
    same('', \Meridian\Domain\Performance::privateNote($row, $userBy('hr@demo.test')));
    check(\Meridian\Domain\Performance::canOneOnOne($ma, (int)$ma['employee_id'], (int)$lead['employee_id']));
    check(!\Meridian\Domain\Performance::canOneOnOne($userBy('hr@demo.test'), (int)$ma['employee_id'], (int)$lead['employee_id']), 'HR nicht');
});
$test('Spesen: Pauschalen, Kürzung, Freigabe', function () use ($userBy, $empOf) {
    $rate = ['full' => 28.0, 'partial' => 14.0];
    same(28.0, \Meridian\Domain\Expenses::dayAmount($rate, 'full', false, false, false));
    same(22.4, \Meridian\Domain\Expenses::dayAmount($rate, 'full', true, false, false), 'Frühstück −20 %');
    same(0.0, \Meridian\Domain\Expenses::dayAmount($rate, 'partial', true, true, false), 'nie negativ');
    $ma = $userBy('ma@demo.test');
    $emp = $empOf($ma);
    $trip = Trips::request($emp, ['city' => 'Paris', 'start_date' => '2030-03-04', 'end_date' => '2030-03-06', 'purpose' => 'Messe'], $ma);
    Trips::decide($trip, true, '', $userBy('lead@demo.test'));
    $id = \Meridian\Domain\Expenses::create($emp, $trip, '', $ma);
    same(['partial', 'full', 'partial'], array_column(Db::all('SELECT kind FROM hr_expense_days WHERE report_id = ? ORDER BY day', [$id]), 'kind'));
    $fr = \Meridian\Domain\Expenses::rate((int)$ma['company_id'], 'FR', '2030-03-04');
    Db::insert('hr_expense_items', ['report_id' => $id, 'expense_date' => '2030-03-04', 'category' => 'transport', 'description' => 'Zug', 'amount' => 120.5, 'created_at' => now()]);
    $t = \Meridian\Domain\Expenses::recalc($id);
    same(round(2 * $fr['partial'] + $fr['full'] + 120.5, 2), $t['total']);
    $r = Db::one('SELECT * FROM hr_expense_reports WHERE id = ?', [$id]);
    check(!\Meridian\Domain\Expenses::canView($r, $userBy('gf@demo.test')), 'Geschäftsführung nicht');
    check(\Meridian\Domain\Expenses::canView($r, $userBy('lead@demo.test')), 'Teamleitung');
    \Meridian\Domain\Expenses::submit($id, $ma);
    throwsDomain(fn() => \Meridian\Domain\Expenses::decide($id, true, '', $ma), 'error.forbidden');
    same('approved', \Meridian\Domain\Expenses::decide($id, true, '', $userBy('lead@demo.test')));
    throwsDomain(fn() => \Meridian\Domain\Expenses::markPaid($id, $userBy('lead@demo.test')), 'error.forbidden');
    \Meridian\Domain\Expenses::markPaid($id, $userBy('hr@demo.test'));
    same('paid', Db::value('SELECT status FROM hr_expense_reports WHERE id = ?', [$id]));
});
$test('Cron: Erinnerungen nur einmal', function () {
    if (!is_dir(MERIDIAN_ROOT . '/storage')) {
        mkdir(MERIDIAN_ROOT . '/storage', 0750, true);
    }
    \Meridian\Core\Mailer::$capture = [];
    $r1 = \Meridian\Domain\Cron::run();
    $first = count(\Meridian\Core\Mailer::$capture);
    \Meridian\Core\Mailer::$capture = [];
    \Meridian\Domain\Cron::run();
    check($first > 0, 'erste Runde verschickt Erinnerungen');
    same(0, count(\Meridian\Core\Mailer::$capture), 'zweite Runde nichts Neues');
    \Meridian\Core\Mailer::$capture = null;
});
if (Db::driver() === 'mysql') {
    $test('Sicherung (MariaDB)', function () {
        $name = \Meridian\Core\Backup::create('test');
        $path = \Meridian\Core\Backup::path($name);
        $sql = str_ends_with($name, '.gz') ? (string)gzdecode((string)file_get_contents($path)) : (string)file_get_contents($path);
        check(str_contains($sql, 'CREATE TABLE `hr_employees`') && str_contains($sql, 'INSERT INTO `hr_users`'), 'Struktur und Daten');
        same(null, \Meridian\Core\Backup::path('../config/config.php'), 'kein Pfad-Ausbruch');
        unlink($path);
    });
}

// ---------- App-Schnittstelle (Android) ----------
$api = function (string $method, string $path, ?string $token = null, array $body = []): array {
    $query = [];
    if (str_contains($path, '?')) {
        [$path, $qs] = explode('?', $path, 2);
        parse_str($qs, $query);
    }
    Auth::actAs(null);
    [$status, $res] = (new \Meridian\Api\Api())->handle($method, '/api/v1' . $path, ['authorization' => $token ? 'Bearer ' . $token : ''], $body, $query);
    Auth::actAs(null);
    return [$status, $res];
};
$appLogin = function (string $email) use ($api): string {
    Db::run('DELETE FROM hr_login_attempts');
    [$s, $r] = $api('POST', '/auth/login', null, ['email' => $email, 'password' => DemoSeeder::PASSWORD, 'device' => 'Pixel Test']);
    same(200, $s, 'Login ' . $email . ' ' . json_encode($r));
    return $r['token'];
};
$test('App: Anmeldung, Token, Abmeldung', function () use ($api, $appLogin) {
    [$s, $r] = $api('GET', '/info');
    same(200, $s);
    check($r['api'] === 1 && $r['push'] === null, 'Info ohne Push');
    Db::run('DELETE FROM hr_login_attempts');
    [$s, $r] = $api('POST', '/auth/login', null, ['email' => 'ma@demo.test', 'password' => 'falsch']);
    same(401, $s, 'falsches Passwort');
    same('login_failed', $r['error']);
    $tok = $appLogin('ma@demo.test');
    same(64, strlen($tok));
    same(0, (int)Db::value('SELECT COUNT(*) FROM hr_api_tokens WHERE token_hash = ?', [$tok]), 'nur Hash gespeichert');
    [$s, $r] = $api('GET', '/me', $tok);
    same(200, $s);
    same('ma@demo.test', $r['email']);
    check($r['modules']['time'] && !$r['approver'], 'Module, keine Freigaben');
    same(401, $api('GET', '/me', str_repeat('0', 64))[0], 'falsches Token');
    same(401, $api('GET', '/me')[0], 'ohne Token');
    same(200, $api('POST', '/auth/logout', $tok)[0]);
    same(401, $api('GET', '/me', $tok)[0], 'nach Abmeldung');
});
$test('App: 2FA-Anmeldung und 2FA-Pflicht', function () use ($api, $userBy) {
    $u = $userBy('hr@demo.test');
    $secret = \Meridian\Core\Totp::newSecret();
    Db::update('hr_users', ['totp_secret' => Crypto::encrypt($secret), 'totp_enabled' => 1], ['id' => $u['id']]);
    Db::run('DELETE FROM hr_login_attempts');
    [$s, $r] = $api('POST', '/auth/login', null, ['email' => 'hr@demo.test', 'password' => DemoSeeder::PASSWORD]);
    check($s === 200 && $r['two_factor'] === true && !isset($r['token']), 'erst Code');
    $challenge = $r['challenge'];
    same(401, $api('POST', '/auth/2fa', null, ['challenge' => $challenge, 'code' => '12345'])[0], 'falscher Code');
    [$s, $r] = $api('POST', '/auth/2fa', null, ['challenge' => $challenge, 'code' => \Meridian\Core\Totp::code($secret)]);
    same(200, $s, json_encode($r));
    check(strlen($r['token']) === 64, 'Token nach Code');
    same(401, $api('POST', '/auth/2fa', null, ['challenge' => $challenge, 'code' => \Meridian\Core\Totp::code($secret)])[0], 'Challenge nur einmal');
    Db::update('hr_users', ['totp_secret' => null, 'totp_enabled' => 0], ['id' => $u['id']]);
    // Pflicht für die Rolle, aber nicht eingerichtet: kein App-Login, bestehende Tokens ungültig
    Settings::set((int)$u['company_id'], 'security.2fa_roles', 'hr');
    Db::run('DELETE FROM hr_login_attempts');
    [$s, $r2] = $api('POST', '/auth/login', null, ['email' => 'hr@demo.test', 'password' => DemoSeeder::PASSWORD]);
    same(403, $s);
    same('2fa_setup_required', $r2['error']);
    same(401, $api('GET', '/me', $r['token'])[0], 'Token gesperrt, solange 2FA fehlt');
    Settings::set((int)$u['company_id'], 'security.2fa_roles', '');
    Db::run('DELETE FROM hr_login_attempts');
});
$test('App: Stempeln, offline nachgetragen, nur einmal verbucht', function () use ($api, $appLogin, $userBy, $empOf) {
    $u = $userBy('ma@demo.test');
    if (TimeClock::openEntry((int)$u['employee_id'])) {
        TimeClock::clockOut($empOf($u));
    }
    Db::run('DELETE FROM hr_time_entries WHERE employee_id = ? AND started_at > ?', [$u['employee_id'], gmdate('Y-m-d H:i:s', time() - 86400 * 3)]);
    $tok = $appLogin('ma@demo.test');
    [$s, $r] = $api('POST', '/clock', $tok, ['action' => 'in', 'place' => 'home']);
    same(200, $s, json_encode($r));
    same('in', $r['status']);
    same('app', Db::value('SELECT source FROM hr_time_entries WHERE employee_id = ? AND ended_at IS NULL', [$u['employee_id']]));
    check((bool)Db::value('SELECT 1 FROM hr_presence WHERE employee_id = ?', [$u['employee_id']]), 'auf dem Globus');
    same('break', $api('POST', '/clock', $tok, ['action' => 'break'])[1]['status']);
    same('in', $api('POST', '/clock', $tok, ['action' => 'break'])[1]['status']);
    same(422, $api('POST', '/clock', $tok, ['action' => 'in'])[0], 'schon eingestempelt');
    same('out', $api('POST', '/clock', $tok, ['action' => 'out'])[1]['status']);
    Db::run('DELETE FROM hr_time_entries WHERE employee_id = ? AND started_at > ?', [$u['employee_id'], gmdate('Y-m-d H:i:s', time() - 86400 * 3)]);
    // Offline: vor 30 Minuten ein-, vor 5 Minuten ausgestempelt, doppelt gesendet
    same('in', $api('POST', '/clock', $tok, ['action' => 'in', 'at' => gmdate('Y-m-d\TH:i:s\Z', time() - 1800), 'client_ref' => 'abc-0'])[1]['status']);
    $at = gmdate('Y-m-d\TH:i:s\Z', time() - 300);
    [$s, $r] = $api('POST', '/clock', $tok, ['action' => 'out', 'at' => $at, 'client_ref' => 'abc-1']);
    same('out', $r['status']);
    same(gmdate('Y-m-d H:i:s', time() - 300), Db::value('SELECT ended_at FROM hr_time_entries WHERE employee_id = ? ORDER BY id DESC LIMIT 1', [$u['employee_id']]));
    [$s, $r] = $api('POST', '/clock', $tok, ['action' => 'out', 'at' => $at, 'client_ref' => 'abc-1']);
    check($s === 200 && $r['duplicate'] === true, 'zweites Senden ignoriert');
    check(!Db::value('SELECT 1 FROM hr_presence WHERE employee_id = ?', [$u['employee_id']]), 'vom Globus');
    // Offline-Einstempeln vor dem letzten Ausstempeln: Konflikt
    same('time.offline_conflict', $api('POST', '/clock', $tok, ['action' => 'in', 'at' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600), 'client_ref' => 'abc-2'])[1]['error']);
    same('time.offline_too_old', $api('POST', '/clock', $tok, ['action' => 'in', 'at' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400 * 3)])[1]['error']);
    [$s, $r] = $api('POST', '/clock', $tok, ['action' => 'in', 'at' => gmdate('Y-m-d\TH:i:s\Z', time() - 240), 'client_ref' => 'abc-3']);
    same('in', $r['status']);
    same('app_offline', Db::value('SELECT source FROM hr_time_entries WHERE employee_id = ? AND ended_at IS NULL', [$u['employee_id']]));
    $api('POST', '/clock', $tok, ['action' => 'out']);
    [$s, $home] = $api('GET', '/home', $tok);
    check($home['clock']['status'] === 'out' && isset($home['vacation']['remaining']), 'Übersicht');
});
$test('App: Urlaub beantragen, Teamleitung genehmigt, Benachrichtigung und Push', function () use ($api, $appLogin, $userBy) {
    $ma = $userBy('ma@demo.test');
    $cid = (int)$ma['company_id'];
    // Push mit selbst erzeugtem Dienstkonto, Google wird simuliert
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);
    \Meridian\Domain\Push::saveServiceAccount($cid, json_encode(['type' => 'service_account', 'project_id' => 'meridian-test', 'private_key' => $pem,
        'client_email' => 'push@meridian-test.iam.gserviceaccount.com', 'token_uri' => 'https://oauth2.googleapis.com/token']));
    Settings::set($cid, 'push.client', json_encode(['api_key' => 'AIzaTest', 'app_id' => '1:42:android:abc', 'project_id' => 'meridian-test', 'sender_id' => '42']));
    $calls = [];
    \Meridian\Domain\Push::$transport = function ($m, $url, $h, $body) use (&$calls, $pem) {
        $calls[] = $url;
        if (str_contains($url, 'oauth2')) {
            parse_str($body, $f);
            [$hd, $cl, $sig] = explode('.', $f['assertion']);
            $pub = openssl_pkey_get_details(openssl_pkey_get_private($pem))['key'];
            $ok = openssl_verify("$hd.$cl", base64_decode(strtr($sig, '-_', '+/')), $pub, OPENSSL_ALGO_SHA256) === 1;
            return $ok ? [200, '{"access_token":"ya29.test","expires_in":3600}'] : [400, '{"error":"invalid_grant"}'];
        }
        $msg = json_decode($body, true)['message'];
        return $msg['token'] === 'gone-device' ? [404, '{"error":{"status":"NOT_FOUND","details":[{"errorCode":"UNREGISTERED"}]}}'] : [200, '{"name":"x"}'];
    };
    $tokMa = $appLogin('ma@demo.test');
    $tokLead = $appLogin('lead@demo.test');
    [, $info] = $api('GET', '/info');
    same('42', $info['push']['sender_id'], 'App bekommt Firebase-Konfiguration');
    same(200, $api('POST', '/device', $tokMa, ['push_token' => 'device-ma', 'app_version' => '1.1.0'])[0]);
    [, $abs] = $api('GET', '/absences', $tokMa);
    $vacation = array_values(array_filter($abs['types'], fn($t) => $t['counts_vacation']))[0];
    $start = (new DateTimeImmutable('monday next week'))->modify('+280 days')->format('Y-m-d');
    $end = (new DateTimeImmutable($start))->modify('+2 days')->format('Y-m-d');
    [$s, $r] = $api('POST', '/absences', $tokMa, ['type_id' => $vacation['id'], 'start' => $start, 'end' => $end, 'note' => 'Familie']);
    same(200, $s, json_encode($r));
    same('pending', $r['status']);
    [, $inbox] = $api('GET', '/approvals', $tokLead);
    $mine = array_values(array_filter($inbox['absences'], fn($a) => $a['id'] === $r['id']));
    same(1, count($mine), 'Antrag bei der Teamleitung');
    same(0, $api('GET', '/approvals', $tokMa)[1]['count'], 'Mitarbeiterin sieht keine Anträge');
    same(422, $api('POST', '/approvals/absence/' . $r['id'], $tokMa, ['decision' => 'approve'])[0], 'eigener Antrag nicht freigebbar');
    [$s, $d] = $api('POST', '/approvals/absence/' . $r['id'], $tokLead, ['decision' => 'approve', 'note' => 'Viel Spaß']);
    same('approved', $d['status']);
    [, $n] = $api('GET', '/notifications', $tokMa);
    check($n['unread'] >= 1 && str_contains($n['items'][0]['title'], 'genehmigt'), 'Benachrichtigung in der App');
    \Meridian\Domain\Push::$capture = null;
    same(1, \Meridian\Domain\Push::flush(), 'Push gesendet');
    check(count(array_filter($calls, fn($c) => str_contains($c, 'oauth2'))) === 1 && count(array_filter($calls, fn($c) => str_contains($c, 'fcm.googleapis.com/v1/projects/meridian-test'))) === 1, 'JWT-Anmeldung + FCM');
    $sent = Db::one('SELECT body FROM hr_push_queue ORDER BY id DESC LIMIT 1');
    check(!str_starts_with($sent['body'], 'Hallo'), 'ohne Anrede');
    [, $n] = $api('POST', '/notifications/read', $tokMa, ['all' => true]);
    same(0, $n['unread']);
    // Gerät deinstalliert: Push-Token wird verworfen
    $api('POST', '/device', $tokMa, ['push_token' => 'gone-device']);
    \Meridian\Domain\Notify::user((int)$ma['id'], 'absence_rejected', ['period' => 'x', 'note' => ''], '/absences');
    \Meridian\Domain\Push::flush();
    same(null, Db::value('SELECT push_token FROM hr_api_tokens WHERE user_id = ? AND revoked_at IS NULL', [$ma['id']]), 'Token verworfen');
    // Einmal-Links nie in App/Push
    $before = (int)Db::value('SELECT COUNT(*) FROM hr_notifications WHERE user_id = ?', [$ma['id']]);
    \Meridian\Domain\Notify::user((int)$ma['id'], 'password_reset', [], '/password/reset?token=abc', true);
    same($before, (int)Db::value('SELECT COUNT(*) FROM hr_notifications WHERE user_id = ?', [$ma['id']]), 'kein Reset-Link in der App');
    \Meridian\Domain\Push::$transport = null;
    foreach (['push.client', 'push.service_account', 'push.access_token'] as $k) {
        Settings::set($cid, $k, '');
    }
});
$test('App: Spesen mit Belegfoto, einreichen, freigeben', function () use ($api, $appLogin, $userBy) {
    $tokMa = $appLogin('ma@demo.test');
    $tokLead = $appLogin('lead@demo.test');
    [$s, $rep] = $api('POST', '/expenses', $tokMa, ['title' => 'Kundentermin Hamburg']);
    same(200, $s, json_encode($rep));
    check($rep['editable'] && $rep['status'] === 'draft', 'Entwurf');
    $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
    [$s, $rep] = $api('POST', '/expenses/' . $rep['id'] . '/items', $tokMa, ['date' => gmdate('Y-m-d'), 'category' => 'transport',
        'description' => 'Bahnticket', 'amount' => '89,90', 'receipt' => ['name' => 'beleg.png', 'data' => $png]]);
    same(200, $s, json_encode($rep));
    same(89.9, $rep['total']);
    check($rep['items'][0]['has_receipt'], 'Beleg gespeichert');
    same(422, $api('POST', '/expenses/' . $rep['id'] . '/items', $tokMa, ['date' => gmdate('Y-m-d'), 'description' => 'x', 'amount' => 0])[0], 'Betrag fehlt');
    same('file.type_not_allowed', $api('POST', '/expenses/' . $rep['id'] . '/items', $tokMa, ['date' => gmdate('Y-m-d'), 'description' => 'x', 'amount' => 5,
        'receipt' => ['name' => 'x.php', 'data' => base64_encode('<?php echo 1;')]])[1]['error'], 'kein PHP als Beleg');
    [$s, $rep] = $api('POST', '/expenses/' . $rep['id'] . '/submit', $tokMa);
    same('submitted', $rep['status']);
    check(!$rep['editable'], 'nicht mehr änderbar');
    [, $inbox] = $api('GET', '/approvals', $tokLead);
    check(in_array($rep['id'], array_column($inbox['expenses'], 'id'), true), 'bei der Teamleitung');
    same('approved', $api('POST', '/approvals/expense/' . $rep['id'], $tokLead, ['decision' => 'approve'])[1]['status']);
    // fremde Abrechnung nicht sichtbar
    same(404, $api('GET', '/expenses/' . $rep['id'], $appLogin('br@demo.test'))[0], 'Betriebsrat sieht keine Spesen');
});
$test('App: Module, Passwortwechsel meldet Geräte ab', function () use ($api, $appLogin, $userBy) {
    $ma = $userBy('ma@demo.test');
    $tok = $appLogin('ma@demo.test');
    Settings::set((int)$ma['company_id'], 'module.expenses', '0');
    [$s, $r] = $api('GET', '/expenses', $tok);
    same(404, $s);
    same('module_off', $r['error']);
    Settings::set((int)$ma['company_id'], 'module.expenses', '1');
    same(200, $api('GET', '/expenses', $tok)[0]);
    \Meridian\Domain\Accounts::setPassword((int)$ma['id'], DemoSeeder::PASSWORD);
    same(401, $api('GET', '/me', $tok)[0], 'nach Passwortwechsel abgemeldet');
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
