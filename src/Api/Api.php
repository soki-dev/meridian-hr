<?php
declare(strict_types=1);

namespace Meridian\Api;

use Meridian\Core\Audit;
use Meridian\Core\Auth;
use Meridian\Core\Db;
use Meridian\Core\I18n;
use Meridian\Domain\Absences;
use Meridian\Domain\Accounts;
use Meridian\Domain\Expenses;
use Meridian\Domain\Files;
use Meridian\Domain\Inbox;
use Meridian\Domain\Modules;
use Meridian\Domain\Permissions;
use Meridian\Domain\Push;
use Meridian\Domain\Team;
use Meridian\Domain\TimeClock;
use Meridian\Domain\Trips;
use Meridian\Domain\VacationCalculator;

/**
 * JSON-Schnittstelle für die Android-App: /api/v1/…
 *
 * Anmeldung mit E-Mail + Passwort (+ 2FA-Code) → Geräte-Token (Bearer). Gespeichert wird nur dessen Hash;
 * Geräte lassen sich unter Konto bzw. Verwaltung abmelden. Keine Sessions, kein CSRF (kein Cookie).
 * Es gelten dieselben Rechte, Module und Datenschutzregeln wie im Browser.
 */
final class Api
{
    public const VERSION = 1;
    public const TOKEN_DAYS = 90;
    private const MAX_BODY = 12 * 1024 * 1024;

    private ?array $user = null;
    private ?array $token = null;

    /** Echte Anfrage beantworten. */
    public static function serve(string $path): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $raw = (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > self::MAX_BODY ? '' : (string)file_get_contents('php://input', false, null, 0, self::MAX_BODY);
        // Manche Hoster verschlucken „Authorization“ – die App sendet das Token zusätzlich als X-Meridian-Token
        $token = $_SERVER['HTTP_X_MERIDIAN_TOKEN'] ?? '';
        $headers = ['authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ($token !== '' ? 'Bearer ' . $token : ''),
            'accept-language' => $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''];
        $res = (new self())->handle($method, $path, $headers, $raw === '' ? [] : (json_decode($raw, true) ?? null), $_GET);
        http_response_code($res[0]);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($res[1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{0:int,1:array} Status und Antwort */
    public function handle(string $method, string $path, array $headers, ?array $body, array $query = []): array
    {
        $path = '/' . trim(substr($path, strlen('/api/v1')), '/');
        if (preg_match('/^(de|en)/i', (string)($headers['accept-language'] ?? ''), $m)) {
            I18n::setLocale(strtolower($m[1]));
        }
        if ($body === null) {
            return $this->error(400, 'bad_json', 'Ungültiges JSON.');
        }
        try {
            $public = ['GET /info' => 'info', 'POST /auth/login' => 'login', 'POST /auth/2fa' => 'twoFactor'];
            $key = $method . ' ' . $path;
            if (isset($public[$key])) {
                return [200, $this->{$public[$key]}($body)];
            }
            if (!$this->authenticate((string)($headers['authorization'] ?? ''))) {
                return $this->error(401, 'unauthorized', t('api.unauthorized'));
            }
            foreach ($this->routes() as [$m, $pattern, $handler, $module]) {
                if ($m !== $method || !preg_match('#^' . $pattern . '$#', $path, $args)) {
                    continue;
                }
                if ($module && !Modules::on((int)$this->user['company_id'], $module)) {
                    return $this->error(404, 'module_off', t('api.module_off'));
                }
                $args = array_map('intval', array_slice($args, 1));
                return [200, $this->{$handler}($body, $query, ...$args)];
            }
            return $this->error(404, 'not_found', t('error.not_found'));
        } catch (ApiError $e) {
            return $this->error($e->status, $e->errorCode, $e->getMessage());
        } catch (\DomainException $e) {
            return $this->error(422, $e->getMessage(), t($e->getMessage()));
        }
    }

    private function routes(): array
    {
        return [
            ['POST', '/auth/logout', 'logout', null],
            ['GET', '/me', 'me', null],
            ['POST', '/device', 'device', null],
            ['GET', '/home', 'home', null],
            ['GET', '/clock', 'clock', 'time'],
            ['POST', '/clock', 'clockAction', 'time'],
            ['GET', '/absences', 'absences', 'absences'],
            ['POST', '/absences', 'absenceRequest', 'absences'],
            ['POST', '/absences/(\d+)/cancel', 'absenceCancel', 'absences'],
            ['GET', '/approvals', 'approvals', null],
            ['POST', '/approvals/absence/(\d+)', 'decideAbsence', 'absences'],
            ['POST', '/approvals/expense/(\d+)', 'decideExpense', 'expenses'],
            ['POST', '/approvals/trip/(\d+)', 'decideTrip', 'trips'],
            ['POST', '/approvals/correction/(\d+)', 'decideCorrection', 'time'],
            ['GET', '/expenses', 'expenses', 'expenses'],
            ['POST', '/expenses', 'expenseCreate', 'expenses'],
            ['GET', '/expenses/(\d+)', 'expense', 'expenses'],
            ['POST', '/expenses/(\d+)/items', 'expenseItem', 'expenses'],
            ['POST', '/expenses/(\d+)/items/(\d+)/delete', 'expenseItemDelete', 'expenses'],
            ['POST', '/expenses/(\d+)/submit', 'expenseSubmit', 'expenses'],
            ['GET', '/notifications', 'notifications', null],
            ['POST', '/notifications/read', 'notificationsRead', null],
        ];
    }

    // ---------------------------------------------------------------- Anmeldung

    private function info(array $b): array
    {
        $cid = $this->defaultCompany();
        return [
            'app' => 'Meridian HR',
            'api' => self::VERSION,
            'server_version' => trim((string)@file_get_contents(MERIDIAN_ROOT . '/VERSION')),
            'company' => (string)preg_replace('/\s*\(Demo\)$/', '', (string)Db::value('SELECT name FROM hr_companies WHERE id = ?', [$cid])),
            'push' => Push::clientConfig($cid),
        ];
    }

    private function login(array $b): array
    {
        $user = Auth::checkPassword((string)($b['email'] ?? ''), (string)($b['password'] ?? ''));
        if (!$user) {
            throw new ApiError(401, 'login_failed', t('login.failed'));
        }
        $this->guardTwoFactorSetup($user);
        $device = $this->deviceName($b);
        if ((int)$user['totp_enabled'] === 1) {
            $challenge = bin2hex(random_bytes(24));
            Db::insert('hr_api_challenges', ['user_id' => (int)$user['id'], 'challenge_hash' => hash('sha256', $challenge),
                'device_name' => $device, 'expires_at' => gmdate('Y-m-d H:i:s', time() + 300), 'created_at' => now()]);
            return ['two_factor' => true, 'challenge' => $challenge];
        }
        return $this->issueToken($user, $device, $b);
    }

    private function twoFactor(array $b): array
    {
        $c = Db::one('SELECT * FROM hr_api_challenges WHERE challenge_hash = ? AND expires_at > ?', [hash('sha256', (string)($b['challenge'] ?? '')), now()]);
        $user = $c ? Db::one('SELECT * FROM hr_users WHERE id = ? AND active = 1', [$c['user_id']]) : null;
        if (!$user) {
            throw new ApiError(401, 'challenge_expired', t('api.challenge_expired'));
        }
        if (!Auth::checkSecondFactor($user, preg_replace('/\s+/', '', (string)($b['code'] ?? '')))) {
            throw new ApiError(401, 'code_invalid', t('2fa.wrong_code'));
        }
        Db::run('DELETE FROM hr_api_challenges WHERE id = ?', [$c['id']]);
        return $this->issueToken($user, $c['device_name'], $b);
    }

    private function guardTwoFactorSetup(array $user): void
    {
        if ((int)$user['totp_enabled'] !== 1 && Accounts::twoFactorRequired((int)$user['company_id'], $user['role'])) {
            throw new ApiError(403, '2fa_setup_required', t('api.2fa_setup_required'));
        }
    }

    private function issueToken(array $user, ?string $device, array $b): array
    {
        $token = bin2hex(random_bytes(32));
        $id = Db::insert('hr_api_tokens', ['user_id' => (int)$user['id'], 'token_hash' => hash('sha256', $token), 'device_name' => $device,
            'platform' => 'android', 'app_version' => mb_substr((string)($b['app_version'] ?? ''), 0, 20) ?: null,
            'created_at' => now(), 'last_used_at' => now(), 'expires_at' => gmdate('Y-m-d H:i:s', time() + self::TOKEN_DAYS * 86400)]);
        Db::update('hr_users', ['last_login_at' => now()], ['id' => $user['id']]);
        Audit::log('login.app', 'user', (int)$user['id'], ['device' => $device, 'token' => $id], $user);
        return ['token' => $token, 'expires_in_days' => self::TOKEN_DAYS, 'user' => $this->userInfo(Auth::load((int)$user['id']))];
    }

    private function deviceName(array $b): ?string
    {
        $n = trim(preg_replace('/[\x00-\x1F]+/', ' ', (string)($b['device'] ?? '')));
        return $n === '' ? null : mb_substr($n, 0, 120);
    }

    private function authenticate(string $header): bool
    {
        if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($header), $m)) {
            return false;
        }
        $t = Db::one('SELECT * FROM hr_api_tokens WHERE token_hash = ? AND revoked_at IS NULL AND expires_at > ?', [hash('sha256', strtolower($m[1])), now()]);
        $user = $t ? Auth::load((int)$t['user_id']) : null;
        if (!$user) {
            return false;
        }
        if (!(int)$user['totp_enabled'] && Accounts::twoFactorRequired((int)$user['company_id'], $user['role'])) {
            return false; // Pflicht nachträglich eingeführt: erst im Browser einrichten
        }
        // Gleitende Laufzeit, höchstens einmal pro Stunde schreiben
        if (!$t['last_used_at'] || strtotime($t['last_used_at'] . ' UTC') < time() - 3600) {
            Db::update('hr_api_tokens', ['last_used_at' => now(), 'expires_at' => gmdate('Y-m-d H:i:s', time() + self::TOKEN_DAYS * 86400)], ['id' => $t['id']]);
        }
        $this->user = $user;
        $this->token = $t;
        Auth::actAs($user);
        I18n::setLocale($user['locale'] ?: 'de');
        return true;
    }

    private function logout(array $b): array
    {
        Db::update('hr_api_tokens', ['revoked_at' => now(), 'push_token' => null], ['id' => $this->token['id']]);
        Audit::log('logout.app', 'user', (int)$this->user['id']);
        return ['ok' => true];
    }

    private function device(array $b): array
    {
        $push = trim((string)($b['push_token'] ?? ''));
        Db::update('hr_api_tokens', ['push_token' => $push !== '' ? mb_substr($push, 0, 255) : null,
            'app_version' => mb_substr((string)($b['app_version'] ?? $this->token['app_version'] ?? ''), 0, 20) ?: null], ['id' => $this->token['id']]);
        if ($push !== '') {
            // Ein Gerät = ein Push-Token: ältere Anmeldungen desselben Geräts nicht doppelt beliefern
            Db::run('UPDATE hr_api_tokens SET push_token = NULL WHERE push_token = ? AND id <> ?', [mb_substr($push, 0, 255), $this->token['id']]);
        }
        return ['ok' => true];
    }

    // ---------------------------------------------------------------- Übersicht

    private function me(array $b, array $q): array
    {
        return $this->userInfo($this->user);
    }

    private function userInfo(array $u): array
    {
        $cid = (int)$u['company_id'];
        $modules = [];
        foreach (['time', 'absences', 'expenses', 'trips'] as $m) {
            $modules[$m] = Modules::on($cid, $m);
        }
        $approver = false;
        foreach (['absences', 'expenses', 'trips', 'time'] as $area) {
            $approver = $approver || Permissions::can($u['role'], "$area.approve_team") || Permissions::can($u['role'], "$area.approve_all");
        }
        return [
            'id' => (int)$u['id'], 'email' => $u['email'], 'name' => Auth::displayName($u), 'first_name' => $u['first_name'],
            'role' => $u['role'], 'role_label' => t('role.' . $u['role']), 'locale' => $u['locale'] ?: 'de',
            'has_employee' => (bool)$u['employee_id'], 'approver' => $approver, 'modules' => $modules,
            'company' => (string)preg_replace('/\s*\(Demo\)$/', '', (string)Db::value('SELECT name FROM hr_companies WHERE id = ?', [$cid])),
            'push' => Push::clientConfig($cid),
        ];
    }

    private function home(array $b, array $q): array
    {
        $out = ['me' => $this->userInfo($this->user), 'approvals' => Inbox::count($this->user),
            'unread' => (int)Db::value('SELECT COUNT(*) FROM hr_notifications WHERE user_id = ? AND read_at IS NULL', [$this->user['id']])];
        $emp = $this->employeeOrNull();
        $cid = (int)$this->user['company_id'];
        if ($emp && Modules::on($cid, 'time')) {
            $out['clock'] = $this->clockState($emp);
        }
        if ($emp && Modules::on($cid, 'absences')) {
            $out['vacation'] = VacationCalculator::balance((int)$emp['id'], (int)gmdate('Y'));
        }
        return $out;
    }

    // ---------------------------------------------------------------- Stempeluhr

    private function clock(array $b, array $q): array
    {
        return $this->clockState($this->employee());
    }

    /** Aktion jetzt oder offline erfasst (at + client_ref, wird nur einmal verbucht). */
    private function clockAction(array $b, array $q): array
    {
        $emp = $this->employee();
        $ref = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($b['client_ref'] ?? ''));
        if ($ref !== '' && Db::value('SELECT client_ref FROM hr_api_events WHERE client_ref = ?', [$ref])) {
            return $this->clockState($emp) + ['duplicate' => true];
        }
        $at = null;
        if (!empty($b['at'])) {
            $ts = strtotime((string)$b['at']);
            if ($ts === false) {
                throw new ApiError(422, 'bad_time', t('time.offline_too_old'));
            }
            $at = abs($ts - time()) > 120 ? gmdate('Y-m-d H:i:s', $ts) : null; // gerade eben = jetzt
        }
        $action = (string)($b['action'] ?? '');
        match ($action) {
            'in' => TimeClock::clockIn($emp, [
                'place' => (string)($b['place'] ?? 'office'),
                'location_id' => (int)($b['location_id'] ?? 0) ?: null,
                'place_label' => (string)($b['place_label'] ?? ''),
                'at' => $at, 'source' => $at ? 'app_offline' : 'app',
            ]),
            'out' => TimeClock::clockOut($emp, $at),
            'break' => $at ? throw new ApiError(422, 'offline_break', t('api.offline_break')) : TimeClock::toggleBreak($emp),
            default => throw new ApiError(422, 'bad_action', 'action: in | out | break'),
        };
        if ($ref !== '') {
            Db::insert('hr_api_events', ['client_ref' => mb_substr($ref, 0, 64), 'user_id' => (int)$this->user['id'], 'result' => $action, 'created_at' => now()]);
        }
        if ($at) {
            Audit::log('time.offline_' . $action, 'employee', (int)$emp['id'], ['at' => $at]);
        }
        return $this->clockState($emp);
    }

    private function clockState(array $emp): array
    {
        $tz = $this->tz($emp);
        $open = TimeClock::openEntry((int)$emp['id']);
        $today = TimeClock::daySummary((int)$emp['id'], (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d'), $tz);
        $week = 0;
        $zone = new \DateTimeZone($tz);
        $monday = new \DateTimeImmutable('monday this week', $zone);
        for ($d = $monday; $d <= new \DateTimeImmutable('today', $zone); $d = $d->modify('+1 day')) {
            $week += TimeClock::daySummary((int)$emp['id'], $d->format('Y-m-d'), $tz)['work'];
        }
        $weekly = (float)(Db::value('SELECT weekly_hours FROM hr_contracts WHERE employee_id = ? ORDER BY start_date DESC LIMIT 1', [$emp['id']]) ?? 40);
        $break = $open ? TimeClock::openBreak((int)$open['id']) : null;
        return [
            'status' => !$open ? 'out' : ($break ? 'break' : 'in'),
            'since' => $open ? $this->iso($open['started_at']) : null,
            'break_since' => $break ? $this->iso($break['started_at']) : null,
            'place' => $open['work_place'] ?? null,
            'place_label' => $open ? t('place.' . $open['work_place']) : null,
            'today_minutes' => (int)$today['work'],
            'week_minutes' => $week,
            'week_target_minutes' => (int)round($weekly * 60),
            'warnings' => array_values(array_map(fn($w) => t($w['code'], $w['vars'] ?? []), $today['warnings'] ?? [])),
            'places' => array_map(fn($p) => ['key' => $p, 'label' => t('place.' . $p)], TimeClock::PLACES),
            'locations' => Db::all('SELECT id, name FROM hr_locations WHERE company_id = ? AND active = 1 ORDER BY name', [$emp['company_id']]),
            'timezone' => $tz,
            'offline_max_hours' => TimeClock::OFFLINE_MAX_HOURS,
        ];
    }

    // ---------------------------------------------------------------- Abwesenheit

    private function absences(array $b, array $q): array
    {
        $emp = $this->employee();
        $year = (int)($q['year'] ?? gmdate('Y'));
        $loc = I18n::locale();
        $rows = Db::all('SELECT a.*, t.name_de, t.name_en, t.color, t.is_sensitive FROM hr_absences a JOIN hr_absence_types t ON t.id = a.type_id
                          WHERE a.employee_id = ? AND a.end_date >= ? ORDER BY a.start_date DESC LIMIT 100', [$emp['id'], ($year - 1) . '-01-01']);
        $today = gmdate('Y-m-d');
        return [
            'year' => $year,
            'balance' => VacationCalculator::balance((int)$emp['id'], $year),
            'types' => array_map(fn($t) => ['id' => (int)$t['id'], 'name' => $loc === 'de' ? $t['name_de'] : $t['name_en'], 'color' => $t['color'],
                'needs_approval' => (bool)$t['needs_approval'], 'counts_vacation' => (bool)$t['counts_vacation'], 'sensitive' => (bool)$t['is_sensitive']],
                Absences::types((int)$emp['company_id'])),
            'items' => array_map(fn($a) => [
                'id' => (int)$a['id'], 'type' => Absences::label($a, $this->user, $loc), 'color' => $a['color'],
                'start' => $a['start_date'], 'end' => $a['end_date'], 'half_day' => (bool)$a['half_day'], 'days' => (float)$a['days'],
                'status' => $a['status'], 'status_label' => t('status.' . $a['status']), 'note' => $a['note'], 'decision_note' => $a['decision_note'],
                'can_cancel' => in_array($a['status'], Absences::OPEN, true) || ($a['status'] === 'approved' && $a['start_date'] > $today),
            ], $rows),
        ];
    }

    private function absenceRequest(array $b, array $q): array
    {
        $emp = $this->employee();
        $start = $this->date($b['start'] ?? null);
        $end = $this->date($b['end'] ?? $b['start'] ?? null);
        if (!$start || !$end) {
            throw new ApiError(422, 'absence.invalid_range', t('absence.invalid_range'));
        }
        $id = Absences::request($emp, (int)($b['type_id'] ?? 0), $start, $end, !empty($b['half_day']), (string)($b['note'] ?? ''), null, $this->user);
        $status = (string)Db::value('SELECT status FROM hr_absences WHERE id = ?', [$id]);
        return ['id' => $id, 'status' => $status, 'status_label' => t('status.' . $status)];
    }

    private function absenceCancel(array $b, array $q, int $id): array
    {
        Absences::cancel($id, $this->user);
        return ['ok' => true];
    }

    // ---------------------------------------------------------------- Freigaben

    private function approvals(array $b, array $q): array
    {
        $u = $this->user;
        $loc = I18n::locale();
        $cid = (int)$u['company_id'];
        $out = ['absences' => [], 'expenses' => [], 'trips' => [], 'corrections' => []];
        if (Modules::on($cid, 'absences')) {
            foreach (Inbox::absences($u) as $a) {
                $out['absences'][] = ['id' => (int)$a['id'], 'who' => $a['first_name'] . ' ' . $a['last_name'], 'type' => Absences::label($a, $u, $loc),
                    'color' => $a['color'], 'start' => $a['start_date'], 'end' => $a['end_date'], 'days' => (float)$a['days'], 'half_day' => (bool)$a['half_day'],
                    'status' => $a['status'], 'note' => (int)$a['is_sensitive'] === 1 ? null : $a['note'],
                    'conflicts' => array_map(fn($c) => $c['first_name'] . ' ' . $c['last_name'] . ' (' . fmt_date($c['start_date']) . ' – ' . fmt_date($c['end_date']) . ')', Absences::conflicts($a))];
            }
        }
        if (Modules::on($cid, 'expenses')) {
            foreach (Inbox::expenses($u) as $r) {
                $out['expenses'][] = ['id' => (int)$r['id'], 'who' => $r['first_name'] . ' ' . $r['last_name'], 'title' => $r['title'],
                    'total' => (float)$r['total'], 'submitted_at' => $this->iso($r['submitted_at']),
                    'items' => (int)Db::value('SELECT COUNT(*) FROM hr_expense_items WHERE report_id = ?', [$r['id']])];
            }
        }
        if (Modules::on($cid, 'trips')) {
            foreach (Inbox::trips($u) as $t) {
                $out['trips'][] = ['id' => (int)$t['id'], 'who' => $t['first_name'] . ' ' . $t['last_name'], 'destination' => $t['destination_city'],
                    'purpose' => $t['purpose'], 'start' => $t['start_date'], 'end' => $t['end_date']];
            }
        }
        if (Modules::on($cid, 'time')) {
            foreach (Inbox::corrections($u) as $c) {
                $tz = $c['timezone'] ?: 'Europe/Berlin';
                $out['corrections'][] = ['id' => (int)$c['id'], 'who' => $c['first_name'] . ' ' . $c['last_name'],
                    'date' => local_time($c['requested_start'], $tz, 'Y-m-d'),
                    'requested' => local_time($c['requested_start'], $tz) . ' – ' . local_time($c['requested_end'], $tz),
                    'previous' => $c['old_start'] ? local_time($c['old_start'], $tz) . ' – ' . local_time($c['old_end'], $tz) : null,
                    'reason' => $c['reason']];
            }
        }
        $out['count'] = count($out['absences']) + count($out['expenses']) + count($out['trips']) + count($out['corrections']);
        return $out;
    }

    private function decideAbsence(array $b, array $q, int $id): array
    {
        return ['status' => Absences::decide($id, $this->approve($b), (string)($b['note'] ?? ''), $this->user)];
    }

    private function decideExpense(array $b, array $q, int $id): array
    {
        return ['status' => Expenses::decide($id, $this->approve($b), (string)($b['note'] ?? ''), $this->user)];
    }

    private function decideTrip(array $b, array $q, int $id): array
    {
        return ['status' => Trips::decide($id, $this->approve($b), (string)($b['note'] ?? ''), $this->user)];
    }

    private function decideCorrection(array $b, array $q, int $id): array
    {
        return ['status' => TimeClock::decideCorrection($id, $this->approve($b), $this->user)];
    }

    private function approve(array $b): bool
    {
        return match ($b['decision'] ?? '') {
            'approve' => true,
            'reject' => false,
            default => throw new ApiError(422, 'bad_decision', 'decision: approve | reject'),
        };
    }

    // ---------------------------------------------------------------- Spesen

    private function expenses(array $b, array $q): array
    {
        $emp = $this->employee();
        return [
            'reports' => array_map(fn($r) => $this->reportSummary($r),
                Db::all('SELECT * FROM hr_expense_reports WHERE employee_id = ? ORDER BY created_at DESC LIMIT 50', [$emp['id']])),
            'trips' => array_map(fn($t) => ['id' => (int)$t['id'], 'destination' => $t['destination_city'], 'purpose' => $t['purpose'], 'start' => $t['start_date'], 'end' => $t['end_date']],
                Db::all("SELECT t.* FROM hr_trips t WHERE t.employee_id = ? AND t.status = 'approved' AND t.start_date <= ?
                          AND NOT EXISTS (SELECT 1 FROM hr_expense_reports r WHERE r.trip_id = t.id) ORDER BY t.start_date DESC",
                    [$emp['id'], gmdate('Y-m-d', strtotime('+7 days'))])),
            'categories' => array_map(fn($c) => ['key' => $c, 'label' => t('expense.cat.' . $c)], Expenses::CATEGORIES),
            'currencies' => Expenses::CURRENCIES,
        ];
    }

    private function expenseCreate(array $b, array $q): array
    {
        $emp = $this->employee();
        $id = Expenses::create($emp, (int)($b['trip_id'] ?? 0) ?: null, trim((string)($b['title'] ?? '')), $this->user);
        return $this->expense([], [], $id);
    }

    private function expense(array $b, array $q, int $id): array
    {
        $r = $this->report($id);
        return $this->reportSummary($r) + [
            'editable' => Expenses::editable($r, $this->user),
            'decision_note' => $r['decision_note'],
            'items' => array_map(fn($i) => ['id' => (int)$i['id'], 'date' => $i['expense_date'], 'category' => $i['category'],
                'category_label' => t('expense.cat.' . $i['category']), 'description' => $i['description'], 'amount' => (float)$i['amount'],
                'original_amount' => $i['original_amount'] !== null ? (float)$i['original_amount'] : null, 'original_currency' => $i['original_currency'],
                'has_receipt' => (bool)$i['file_id']],
                Db::all('SELECT * FROM hr_expense_items WHERE report_id = ? ORDER BY expense_date, id', [$id])),
            'days' => array_map(fn($d) => ['day' => $d['day'], 'country' => $d['country'], 'kind' => $d['kind'], 'amount' => (float)$d['amount'],
                'breakfast' => (bool)$d['breakfast'], 'lunch' => (bool)$d['lunch'], 'dinner' => (bool)$d['dinner']],
                Db::all('SELECT * FROM hr_expense_days WHERE report_id = ? ORDER BY day', [$id])),
        ];
    }

    private function reportSummary(array $r): array
    {
        return ['id' => (int)$r['id'], 'title' => $r['title'], 'status' => $r['status'], 'status_label' => t('expense.status.' . $r['status']),
            'total' => (float)$r['total'], 'per_diem_total' => (float)$r['per_diem_total'], 'trip_id' => $r['trip_id'] ? (int)$r['trip_id'] : null,
            'created_at' => $this->iso($r['created_at'])];
    }

    /** Beleg als Base64 im JSON (Foto aus der Kamera, in der App verkleinert). */
    private function expenseItem(array $b, array $q, int $id): array
    {
        $r = $this->report($id);
        if (!Expenses::editable($r, $this->user)) {
            throw new ApiError(403, 'error.forbidden', t('error.forbidden'));
        }
        $amount = round((float)str_replace(',', '.', (string)($b['amount'] ?? 0)), 2);
        $date = $this->date($b['date'] ?? null);
        $desc = trim((string)($b['description'] ?? ''));
        if ($amount <= 0 || !$date || $desc === '') {
            throw new ApiError(422, 'expense.item_invalid', t('expense.item_invalid'));
        }
        $fileId = null;
        if (!empty($b['receipt']['data'])) {
            $data = base64_decode((string)$b['receipt']['data'], true);
            if ($data === false || $data === '') {
                throw new ApiError(422, 'file.upload_failed', t('file.upload_failed'));
            }
            $tmp = tempnam(sys_get_temp_dir(), 'mhr');
            file_put_contents($tmp, $data);
            try {
                $fileId = Files::storePath($tmp, (string)($b['receipt']['name'] ?? 'beleg.jpg'), ['company_id' => $this->user['company_id'], 'owner_type' => 'expense',
                    'owner_id' => $id, 'category' => 'other', 'title' => 'Beleg ' . mb_substr($desc, 0, 100), 'uploaded_by' => $this->user['id']]);
            } finally {
                @unlink($tmp);
            }
        }
        $cur = in_array($b['currency'] ?? 'EUR', Expenses::CURRENCIES, true) ? (string)($b['currency'] ?? 'EUR') : 'EUR';
        $orig = round((float)($b['original_amount'] ?? 0), 2);
        Db::insert('hr_expense_items', ['report_id' => $id, 'expense_date' => $date,
            'category' => in_array($b['category'] ?? '', Expenses::CATEGORIES, true) ? $b['category'] : 'other',
            'description' => mb_substr($desc, 0, 255), 'amount' => $amount,
            'original_amount' => $cur !== 'EUR' && $orig > 0 ? $orig : null, 'original_currency' => $cur !== 'EUR' ? $cur : null,
            'file_id' => $fileId, 'created_at' => now()]);
        Expenses::recalc($id);
        return $this->expense([], [], $id);
    }

    private function expenseItemDelete(array $b, array $q, int $id, int $itemId): array
    {
        $r = $this->report($id);
        $item = Db::one('SELECT * FROM hr_expense_items WHERE id = ? AND report_id = ?', [$itemId, $id]);
        if (!$item || !Expenses::editable($r, $this->user)) {
            throw new ApiError(403, 'error.forbidden', t('error.forbidden'));
        }
        if ($item['file_id']) {
            Files::delete((int)$item['file_id']);
        }
        Db::run('DELETE FROM hr_expense_items WHERE id = ?', [$itemId]);
        Expenses::recalc($id);
        return $this->expense([], [], $id);
    }

    private function expenseSubmit(array $b, array $q, int $id): array
    {
        Expenses::submit($id, $this->user);
        return $this->expense([], [], $id);
    }

    private function report(int $id): array
    {
        $r = Db::one('SELECT * FROM hr_expense_reports WHERE id = ?', [$id]);
        if (!$r || !Expenses::canView($r, $this->user)) {
            throw new ApiError(404, 'not_found', t('error.not_found'));
        }
        return $r;
    }

    // ---------------------------------------------------------------- Benachrichtigungen

    private function notifications(array $b, array $q): array
    {
        $after = (int)($q['after'] ?? 0);
        $rows = Db::all('SELECT id, title, body, link, read_at, created_at FROM hr_notifications WHERE user_id = ? AND id > ? ORDER BY id DESC LIMIT 50',
            [$this->user['id'], $after]);
        return [
            'unread' => (int)Db::value('SELECT COUNT(*) FROM hr_notifications WHERE user_id = ? AND read_at IS NULL', [$this->user['id']]),
            'items' => array_map(fn($n) => ['id' => (int)$n['id'], 'title' => $n['title'], 'body' => $n['body'], 'link' => $n['link'],
                'read' => $n['read_at'] !== null, 'created_at' => $this->iso($n['created_at'])], $rows),
        ];
    }

    private function notificationsRead(array $b, array $q): array
    {
        $ids = array_values(array_filter(array_map('intval', (array)($b['ids'] ?? []))));
        if (!empty($b['all'])) {
            Db::run('UPDATE hr_notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $this->user['id']]);
        } elseif ($ids) {
            Db::run('UPDATE hr_notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL AND id IN (' . Db::in($ids) . ')',
                array_merge([now(), $this->user['id']], $ids));
        }
        return $this->notifications([], []);
    }

    // ---------------------------------------------------------------- Helfer

    private function employeeOrNull(): ?array
    {
        return $this->user['employee_id'] ? Db::one('SELECT * FROM hr_employees WHERE id = ?', [$this->user['employee_id']]) : null;
    }

    private function employee(): array
    {
        return $this->employeeOrNull() ?? throw new ApiError(409, 'no_employee', t('error.no_employee'));
    }

    private function tz(array $emp): string
    {
        return $emp['location_id'] ? ((string)Db::value('SELECT timezone FROM hr_locations WHERE id = ?', [$emp['location_id']]) ?: 'Europe/Berlin') : 'Europe/Berlin';
    }

    private function iso(?string $utc): ?string
    {
        return $utc ? gmdate('Y-m-d\TH:i:s\Z', strtotime($utc . ' UTC')) : null;
    }

    private function date(mixed $v): ?string
    {
        $v = (string)$v;
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)) ? $v : null;
    }

    private function defaultCompany(): int
    {
        return (int)($GLOBALS['config']['public_company_id'] ?? 0) ?: (int)Db::value('SELECT MIN(id) FROM hr_companies');
    }

    private function error(int $status, string $code, string $message): array
    {
        return [$status, ['error' => $code, 'message' => $message]];
    }
}
