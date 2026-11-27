<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\Settings;
use Meridian\Core\View;
use Meridian\Domain\Permissions;

final class AdminController
{
    use Concerns;

    public function index(): void
    {
        if (!can('admin.settings') && !can('admin.users')) {
            require_cap('admin.settings');
        }
        $cid = (int)$this->user()['company_id'];
        $settings = [];
        foreach (Settings::DEFAULTS as $k => $_) {
            $settings[$k] = Settings::get($cid, $k);
        }
        View::render('admin/index', [
            'title' => t('nav.admin'),
            'settings' => $settings,
            'modules' => array_map(fn($m) => \Meridian\Domain\Modules::on($cid, $m) || Settings::get($cid, 'module.' . $m) !== '0', array_combine(array_keys(\Meridian\Domain\Modules::ALL), array_keys(\Meridian\Domain\Modules::ALL))),
            'locations' => Db::all('SELECT l.*, (SELECT COUNT(*) FROM hr_employees e WHERE e.location_id = l.id AND e.status <> \'left\') AS headcount
                                     FROM hr_locations l WHERE l.company_id = ? ORDER BY l.name', [$cid]),
            'departments' => Db::all('SELECT d.*, (SELECT COUNT(*) FROM hr_employees e WHERE e.department_id = d.id AND e.status <> \'left\') AS headcount
                                       FROM hr_departments d WHERE d.company_id = ? ORDER BY d.name', [$cid]),
            'users' => can('admin.users') ? Db::all('SELECT u.id, u.email, u.role, u.active, u.last_login_at, u.totp_enabled, e.first_name, e.last_name
                                                    FROM hr_users u LEFT JOIN hr_employees e ON e.id = u.employee_id WHERE u.company_id = ? ORDER BY u.email', [$cid]) : [],
            'employeesWithoutUser' => can('admin.users') ? Db::all('SELECT e.id, e.first_name, e.last_name, e.email FROM hr_employees e
                                                    WHERE e.company_id = ? AND e.status <> \'left\' AND e.id NOT IN (SELECT employee_id FROM hr_users WHERE employee_id IS NOT NULL)
                                                    ORDER BY e.last_name', [$cid]) : [],
            'timezones' => \DateTimeZone::listIdentifiers(),
            'backups' => can('admin.settings') ? \Meridian\Core\Backup::list() : [],
            'app' => [
                'push' => \Meridian\Domain\Push::enabled($cid),
                'account' => \Meridian\Domain\Push::serviceAccountEmail($cid),
                'client' => json_decode(Settings::get($cid, 'push.client'), true) ?: [],
                'devices' => AppController::devices(null, $cid),
                'apk' => AppController::apkUrl(),
            ],
            'system' => [
                'version' => trim((string)@file_get_contents(MERIDIAN_ROOT . '/VERSION')) ?: 'dev',
                'cron_url' => !empty($GLOBALS['config']['cron_token']) ? absolute_url('/cron?token=' . $GLOBALS['config']['cron_token']) : null,
                'cron_last' => @file_get_contents(MERIDIAN_ROOT . '/storage/cron.last') ?: null,
                'mail' => \Meridian\Core\Mailer::enabled(),
                'mail_from' => $GLOBALS['config']['mail']['from_email'] ?? '',
                'queue_open' => (int)Db::value('SELECT COUNT(*) FROM hr_mail_queue WHERE sent_at IS NULL'),
                'queue_failed' => (int)Db::value('SELECT COUNT(*) FROM hr_mail_queue WHERE sent_at IS NULL AND attempts >= 5'),
                'last_error' => Db::value('SELECT last_error FROM hr_mail_queue WHERE last_error IS NOT NULL ORDER BY id DESC LIMIT 1'),
                'php' => PHP_VERSION, 'db' => Db::driver(),
            ],
        ]);
    }

    public function settings(): void
    {
        require_cap('admin.settings');
        $cid = (int)$this->user()['company_id'];
        $changed = [];
        foreach (Settings::DEFAULTS as $k => $default) {
            $field = str_replace('.', '_', $k);
            if ($k === 'security.2fa_roles') {
                if (input('security_form') !== '1') {
                    continue;
                }
                $roles = array_values(array_intersect(Permissions::ROLES, (array)($_POST['security_2fa_roles'] ?? [])));
                $v = implode(',', $roles);
                if (Settings::get($cid, $k) !== $v) {
                    $changed[$k] = ['from' => Settings::get($cid, $k), 'to' => $v];
                    Settings::set($cid, $k, $v);
                }
                continue;
            }
            $checkbox = in_array($k, ['globe.employees_see_names', 'absence.two_step', 'recruiting.career_page'], true);
            if (!array_key_exists($field, $_POST) && !$checkbox) {
                continue;
            }
            $v = input($field, '0');
            $v = match ($k) {
                'globe.max_precision' => in_array($v, ['location', 'city'], true) ? $v : 'location',
                'globe.employees_see_names', 'absence.two_step', 'recruiting.career_page' => $v === '1' ? '1' : '0',
                'reports.min_group' => (string)max(2, min(50, (int)$v)),
                'security.password_min' => (string)max(8, min(64, (int)$v)),
                'security.session_minutes' => (string)max(5, min(1440, (int)$v)),
                default => (string)max(1, min(36500, (int)$v)),
            };
            if (Settings::get($cid, $k) !== $v) {
                $changed[$k] = ['from' => Settings::get($cid, $k), 'to' => $v];
                Settings::set($cid, $k, $v);
            }
        }
        if (input('modules_form') === '1') {
            foreach (array_keys(\Meridian\Domain\Modules::ALL) as $m) {
                $v = input('module_' . $m) === '1' ? '1' : '0';
                $old = Settings::get($cid, 'module.' . $m) === '0' ? '0' : '1';
                if ($old !== $v) {
                    $changed['module.' . $m] = ['from' => $old, 'to' => $v];
                    Settings::set($cid, 'module.' . $m, $v);
                }
            }
        }
        if ($changed) {
            // Änderungen an Ortung & Fristen sind für Betriebsrat/DSB nachvollziehbar
            Audit::log('settings.changed', 'company', $cid, $changed);
        }
        flash(t('admin.saved'));
        redirect('/admin');
    }

    public function location(): void
    {
        require_cap('admin.settings');
        $cid = (int)$this->user()['company_id'];
        $tz = input('timezone');
        $data = [
            'name' => mb_substr(input('name'), 0, 190), 'city' => mb_substr(input('city'), 0, 120),
            'country' => strtoupper(substr(input('country', 'DE'), 0, 2)), 'region' => strtoupper(substr(input('region'), 0, 10)) ?: null,
            'lat' => max(-90, min(90, (float)str_replace(',', '.', input('lat')))), 'lng' => max(-180, min(180, (float)str_replace(',', '.', input('lng')))),
            'timezone' => in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : 'Europe/Berlin',
            'kind' => in_array(input('kind'), ['office', 'site', 'client'], true) ? input('kind') : 'office',
            'active' => input('active', '1') === '1' ? 1 : 0,
        ];
        if ($data['name'] === '' || $data['city'] === '') {
            flash(t('admin.invalid'), 'error');
            redirect('/admin');
        }
        $id = (int)input('id');
        if ($id) {
            Db::update('hr_locations', $data, ['id' => $id, 'company_id' => $cid]);
        } else {
            $id = Db::insert('hr_locations', $data + ['company_id' => $cid]);
        }
        Audit::log('location.saved', 'location', $id, $data);
        flash(t('admin.saved'));
        redirect('/admin#locations');
    }

    public function department(): void
    {
        require_cap('admin.settings');
        $cid = (int)$this->user()['company_id'];
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', input('color')) ? input('color') : '#3b6cf6';
        $name = mb_substr(input('name'), 0, 190);
        if ($name === '') {
            flash(t('admin.invalid'), 'error');
            redirect('/admin');
        }
        $id = (int)input('id');
        if ($id) {
            Db::update('hr_departments', ['name' => $name, 'color' => $color], ['id' => $id, 'company_id' => $cid]);
        } else {
            $id = Db::insert('hr_departments', ['company_id' => $cid, 'name' => $name, 'color' => $color]);
        }
        Audit::log('department.saved', 'department', $id, ['name' => $name]);
        flash(t('admin.saved'));
        redirect('/admin#departments');
    }

    /** Zugang anlegen oder Rolle/Status ändern. Neues Passwort wird einmalig angezeigt. */
    public function saveUser(): void
    {
        require_cap('admin.users');
        $me = $this->user();
        $cid = (int)$me['company_id'];
        $role = input('role');
        if (!in_array($role, Permissions::ROLES, true)) {
            flash(t('admin.invalid'), 'error');
            redirect('/admin#users');
        }
        // Nur HR-Leitung darf HR-Leitung vergeben
        if ($role === 'hr_lead' && $me['role'] !== 'hr_lead') {
            flash(t('error.forbidden'), 'error');
            redirect('/admin#users');
        }
        $id = (int)input('id');
        if ($id) {
            if ($id === (int)$me['id']) {
                flash(t('admin.not_self'), 'error');
                redirect('/admin#users');
            }
            $target = Db::one('SELECT role FROM hr_users WHERE id = ? AND company_id = ?', [$id, $cid]);
            if (!$target || ($target['role'] === 'hr_lead' && $me['role'] !== 'hr_lead')) {
                flash(t('error.forbidden'), 'error');
                redirect('/admin#users');
            }
            if (input('action') === 'reset2fa') {
                Db::update('hr_users', ['totp_secret' => null, 'totp_enabled' => 0, 'recovery_codes' => null], ['id' => $id, 'company_id' => $cid]);
                Audit::log('2fa.reset_by_admin', 'user', $id);
                flash(t('admin.2fa_reset'));
                redirect('/admin#users');
            }
            if (input('action') === 'reinvite') {
                $token = \Meridian\Domain\Accounts::invite($id);
                $email = (string)Db::value('SELECT email FROM hr_users WHERE id = ?', [$id]);
                flash(\Meridian\Domain\Accounts::mailAvailable() ? t('admin.user_invited', ['email' => $email])
                    : t('admin.user_invite_link', ['email' => $email, 'link' => absolute_url('/password/reset?token=' . $token . '&invite=1')]));
                redirect('/admin#users');
            }
            $active = input('active', '1') === '1' ? 1 : 0;
            Db::update('hr_users', ['role' => $role, 'active' => $active], ['id' => $id, 'company_id' => $cid]);
            Audit::log('user.updated', 'user', $id, ['role' => $role, 'active' => $active]);
            flash(t('admin.saved'));
        } else {
            $empId = (int)input('employee_id');
            $emp = Db::one('SELECT id, email FROM hr_employees WHERE id = ? AND company_id = ?', [$empId, $cid]);
            $email = mb_strtolower(input('email') ?: (string)($emp['email'] ?? ''));
            if (!$emp || !filter_var($email, FILTER_VALIDATE_EMAIL) || Db::value('SELECT id FROM hr_users WHERE email = ?', [$email])) {
                flash(t('admin.user_invalid'), 'error');
                redirect('/admin#users');
            }
            // Kein bekanntes Passwort: Die Person setzt es selbst über den Einladungslink
            $id = Db::insert('hr_users', ['company_id' => $cid, 'employee_id' => $empId, 'email' => $email,
                'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), 'role' => $role, 'locale' => \Meridian\Core\I18n::locale(), 'active' => 1, 'created_at' => now()]);
            Audit::log('user.created', 'user', $id, ['role' => $role, 'employee_id' => $empId]);
            $token = \Meridian\Domain\Accounts::invite($id);
            if (\Meridian\Domain\Accounts::mailAvailable()) {
                flash(t('admin.user_invited', ['email' => $email]));
            } else {
                // Ohne Mailversand: Link einmalig anzeigen, damit er sicher weitergegeben werden kann
                flash(t('admin.user_invite_link', ['email' => $email, 'link' => absolute_url('/password/reset?token=' . $token . '&invite=1')]));
            }
        }
        redirect('/admin#users');
    }

    /** Testmail an die eigene Adresse (prüft die SMTP-Einstellungen aus der Konfiguration). */
    public function testMail(): void
    {
        require_cap('admin.settings');
        $u = $this->user();
        try {
            \Meridian\Core\Mailer::test($GLOBALS['config']['mail'] ?? [], $u['email']);
            flash(t('admin.mail_ok', ['email' => $u['email']]));
        } catch (\Throwable $e) {
            flash(t('admin.mail_failed') . ' ' . $e->getMessage(), 'error');
        }
        redirect('/admin#system');
    }

    public function backup(): void
    {
        require_cap('admin.settings');
        try {
            $name = \Meridian\Core\Backup::create('manual');
            \Meridian\Core\Backup::prune(10);
            Audit::log('backup.created', 'company', (int)$this->user()['company_id'], ['file' => $name]);
            flash(t('admin.backup_done', ['name' => $name]));
        } catch (\Throwable $e) {
            flash(t('admin.backup_failed') . ' ' . $e->getMessage(), 'error');
        }
        redirect('/admin#backups');
    }

    public function downloadBackup(): void
    {
        require_cap('admin.settings');
        $path = \Meridian\Core\Backup::path(input('file'));
        if (!$path) {
            $this->notFound();
        }
        Audit::log('backup.downloaded', 'company', (int)$this->user()['company_id'], ['file' => basename($path)]);
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        readfile($path);
    }

    public function audit(): void
    {
        require_cap('audit.view');
        $cid = (int)$this->user()['company_id'];
        View::render('admin/audit', [
            'title' => t('nav.audit'),
            'rows' => Db::all('SELECT a.*, u.email FROM hr_audit_log a LEFT JOIN hr_users u ON u.id = a.user_id WHERE a.company_id = ? ORDER BY a.id DESC LIMIT 200', [$cid]),
            'access' => Db::all('SELECT a.*, u.email, e.first_name, e.last_name FROM hr_access_log a JOIN hr_users u ON u.id = a.user_id
                                   JOIN hr_employees e ON e.id = a.employee_id WHERE a.company_id = ? ORDER BY a.id DESC LIMIT 100', [$cid]),
        ]);
    }
}
