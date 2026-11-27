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
            'locations' => Db::all('SELECT l.*, (SELECT COUNT(*) FROM hr_employees e WHERE e.location_id = l.id AND e.status <> \'left\') AS headcount
                                     FROM hr_locations l WHERE l.company_id = ? ORDER BY l.name', [$cid]),
            'departments' => Db::all('SELECT d.*, (SELECT COUNT(*) FROM hr_employees e WHERE e.department_id = d.id AND e.status <> \'left\') AS headcount
                                       FROM hr_departments d WHERE d.company_id = ? ORDER BY d.name', [$cid]),
            'users' => can('admin.users') ? Db::all('SELECT u.id, u.email, u.role, u.active, u.last_login_at, e.first_name, e.last_name
                                                    FROM hr_users u LEFT JOIN hr_employees e ON e.id = u.employee_id WHERE u.company_id = ? ORDER BY u.email', [$cid]) : [],
            'employeesWithoutUser' => can('admin.users') ? Db::all('SELECT e.id, e.first_name, e.last_name, e.email FROM hr_employees e
                                                    WHERE e.company_id = ? AND e.status <> \'left\' AND e.id NOT IN (SELECT employee_id FROM hr_users WHERE employee_id IS NOT NULL)
                                                    ORDER BY e.last_name', [$cid]) : [],
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function settings(): void
    {
        require_cap('admin.settings');
        $cid = (int)$this->user()['company_id'];
        $changed = [];
        foreach (Settings::DEFAULTS as $k => $default) {
            $field = str_replace('.', '_', $k);
            $checkbox = in_array($k, ['globe.employees_see_names', 'absence.two_step', 'recruiting.career_page'], true);
            if (!array_key_exists($field, $_POST) && !$checkbox) {
                continue;
            }
            $v = input($field, '0');
            $v = match ($k) {
                'globe.max_precision' => in_array($v, ['location', 'city'], true) ? $v : 'location',
                'globe.employees_see_names', 'absence.two_step', 'recruiting.career_page' => $v === '1' ? '1' : '0',
                'reports.min_group' => (string)max(2, min(50, (int)$v)),
                default => (string)max(1, min(36500, (int)$v)),
            };
            if (Settings::get($cid, $k) !== $v) {
                $changed[$k] = ['from' => Settings::get($cid, $k), 'to' => $v];
                Settings::set($cid, $k, $v);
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
            $password = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'Kx'), '=');
            $id = Db::insert('hr_users', ['company_id' => $cid, 'employee_id' => $empId, 'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role, 'locale' => 'de', 'active' => 1, 'created_at' => now()]);
            Audit::log('user.created', 'user', $id, ['role' => $role, 'employee_id' => $empId]);
            flash(t('admin.user_created', ['email' => $email, 'password' => $password]));
        }
        redirect('/admin#users');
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
