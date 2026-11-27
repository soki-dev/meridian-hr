<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Db;
use Meridian\Core\View;
use Meridian\Domain\Employees;
use Meridian\Domain\Team;
use Meridian\Domain\VacationCalculator;

final class EmployeeController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $ids = Team::visibleEmployeeIds($u);
        if ($ids !== null && count($ids) <= 1) {
            redirect($u['employee_id'] ? '/employees/' . $u['employee_id'] : '/');
        }
        $q = input('q');
        $where = 'e.company_id = ?';
        $params = [$u['company_id']];
        if ($ids !== null) {
            $where .= ' AND e.id IN (' . Db::in($ids) . ')';
            $params = array_merge($params, $ids);
        }
        if ($q !== '') {
            $where .= ' AND (e.first_name LIKE ? OR e.last_name LIKE ? OR e.job_title LIKE ? OR e.personnel_no LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        foreach (['department_id', 'location_id'] as $f) {
            if ((int)input($f)) {
                $where .= " AND e.$f = ?";
                $params[] = (int)input($f);
            }
        }
        $rows = Db::all("SELECT e.*, d.name AS department, d.color AS department_color, l.name AS location,
                                (SELECT p.status FROM hr_presence p WHERE p.employee_id = e.id) AS presence
                           FROM hr_employees e LEFT JOIN hr_departments d ON d.id = e.department_id LEFT JOIN hr_locations l ON l.id = e.location_id
                          WHERE $where ORDER BY e.last_name, e.first_name", $params);
        View::render('employees', [
            'title' => t('nav.employees'), 'rows' => $rows, 'q' => $q,
            'departments' => Db::all('SELECT id, name FROM hr_departments WHERE company_id = ? ORDER BY name', [$u['company_id']]),
            'locations' => Db::all('SELECT id, name FROM hr_locations WHERE company_id = ? ORDER BY name', [$u['company_id']]),
        ]);
    }

    public function show(int $id): void
    {
        $u = $this->user();
        if (!Team::canSee($u, $id)) {
            $this->notFound();
        }
        $emp = Employees::find($id, (int)$u['company_id']);
        $own = (int)$u['employee_id'] === $id;
        $hr = can('employees.view_all');
        View::render('employee', [
            'title' => $emp['first_name'] . ' ' . $emp['last_name'],
            'e' => $emp,
            'own' => $own,
            'hr' => $hr,
            'fields' => ($own || $hr) ? Employees::fields($id, $u) : [],
            'contract' => ($own || $hr) ? Db::one('SELECT * FROM hr_contracts WHERE employee_id = ? ORDER BY start_date DESC LIMIT 1', [$id]) : null,
            'balance' => VacationCalculator::balance($id, (int)gmdate('Y')),
            'presence' => Db::one('SELECT p.*, l.name AS location FROM hr_presence p LEFT JOIN hr_locations l ON l.id = p.location_id WHERE p.employee_id = ?', [$id]),
            'tasks' => Db::all("SELECT * FROM hr_tasks WHERE assignee_id = ? AND status <> 'done' ORDER BY due_date", [$id]),
            'reports' => Db::all('SELECT id, first_name, last_name, job_title FROM hr_employees WHERE manager_id = ? ORDER BY last_name', [$id]),
            'history' => $hr ? Db::all("SELECT a.*, u.email FROM hr_audit_log a LEFT JOIN hr_users u ON u.id = a.user_id
                                        WHERE a.entity = 'employee' AND a.entity_id = ? ORDER BY a.id DESC LIMIT 20", [$id]) : [],
            'files' => ($own || $hr) ? array_values(array_filter(\Meridian\Domain\Files::forOwner('employee', $id), fn($f) => \Meridian\Domain\Files::canView($f, $u))) : [],
            'qualifications' => Db::all('SELECT * FROM hr_qualifications WHERE employee_id = ? ORDER BY valid_until IS NULL, valid_until', [$id]),
            'assets' => ($own || $hr || can('assets.manage')) ? Db::all('SELECT * FROM hr_assets WHERE employee_id = ? ORDER BY type', [$id]) : [],
            'processes' => Db::all('SELECT * FROM hr_processes WHERE employee_id = ? ORDER BY created_at DESC', [$id]),
            'docTemplates' => can('documents.manage') ? Db::all('SELECT id, name FROM hr_document_templates WHERE company_id = ? ORDER BY name', [$u['company_id']]) : [],
            'trips' => ($own || $hr) ? Db::all("SELECT * FROM hr_trips WHERE employee_id = ? AND status IN ('approved','pending') AND end_date >= ? ORDER BY start_date", [$id, gmdate('Y-m-d')]) : [],
            'accessLog' => ($own || can('audit.view')) ? Db::all('SELECT a.area, a.created_at, u.role FROM hr_access_log a JOIN hr_users u ON u.id = a.user_id
                                        WHERE a.employee_id = ? ORDER BY a.id DESC LIMIT 10', [$id]) : [],
        ]);
    }

    public function addQualification(int $id): void
    {
        require_cap('qualifications.manage');
        $u = $this->user();
        if (!Team::canSee($u, $id) || input('name') === '') {
            $this->notFound();
        }
        Db::insert('hr_qualifications', ['employee_id' => $id, 'name' => mb_substr(input('name'), 0, 190),
            'kind' => in_array(input('kind'), ['certificate', 'license', 'permit', 'training', 'skill'], true) ? input('kind') : 'certificate',
            'valid_until' => input_date('valid_until'), 'created_by' => $u['id'], 'created_at' => now()]);
        \Meridian\Core\Audit::log('qualification.added', 'employee', $id, ['name' => input('name')]);
        redirect('/employees/' . $id . '#qualifications');
    }

    public function deleteQualification(int $id): void
    {
        require_cap('qualifications.manage');
        $q = Db::one('SELECT q.* FROM hr_qualifications q JOIN hr_employees e ON e.id = q.employee_id WHERE q.id = ? AND e.company_id = ?', [$id, $this->user()['company_id']]);
        if (!$q) {
            $this->notFound();
        }
        Db::run('DELETE FROM hr_qualifications WHERE id = ?', [$id]);
        \Meridian\Core\Audit::log('qualification.removed', 'employee', (int)$q['employee_id'], ['name' => $q['name']]);
        redirect('/employees/' . $q['employee_id'] . '#qualifications');
    }

    public function create(): void
    {
        require_cap('employees.edit');
        $this->form(null);
    }

    public function edit(int $id): void
    {
        require_cap('employees.edit');
        $this->form($id);
    }

    public function store(): void
    {
        require_cap('employees.edit');
        $this->save(null);
    }

    public function update(int $id): void
    {
        require_cap('employees.edit');
        $this->save($id);
    }

    private function form(?int $id): void
    {
        $u = $this->user();
        $emp = $id ? Employees::find($id, (int)$u['company_id']) : null;
        if ($id && !$emp) {
            $this->notFound();
        }
        View::render('employee_form', [
            'title' => $emp ? t('employee.edit') : t('employee.new'),
            'e' => $emp ?? [],
            'fields' => $id ? Employees::fields($id, $u) : array_fill_keys(array_keys(array_filter(Employees::FIELDS, fn($d) => !$d['sensitive'] || can('employees.sensitive'))), ''),
            'contract' => $id ? Db::one('SELECT * FROM hr_contracts WHERE employee_id = ? ORDER BY start_date DESC LIMIT 1', [$id]) : null,
            'departments' => Db::all('SELECT id, name FROM hr_departments WHERE company_id = ? ORDER BY name', [$u['company_id']]),
            'locations' => Db::all('SELECT id, name FROM hr_locations WHERE company_id = ? ORDER BY name', [$u['company_id']]),
            'managers' => Db::all("SELECT id, first_name, last_name FROM hr_employees WHERE company_id = ? AND status <> 'left' AND id <> ? ORDER BY last_name", [$u['company_id'], $id ?? 0]),
        ]);
    }

    private function save(?int $id): void
    {
        $u = $this->user();
        if (input('first_name') === '' || input('last_name') === '') {
            flash(t('employee.name_required'), 'error');
            $this->back('/employees');
        }
        $intOrNull = function (string $k) use ($u): ?int {
            $v = (int)input($k);
            return $v ?: null;
        };
        $base = [
            'personnel_no' => input('personnel_no') ?: null, 'first_name' => input('first_name'), 'last_name' => input('last_name'),
            'email' => input('email') ?: null, 'phone' => input('phone') ?: null, 'job_title' => input('job_title') ?: null,
            'department_id' => $intOrNull('department_id'), 'location_id' => $intOrNull('location_id'), 'manager_id' => $intOrNull('manager_id'),
            'languages' => input('languages') ?: null, 'entry_date' => input_date('entry_date'), 'exit_date' => input_date('exit_date'),
            'status' => in_array(input('status'), ['active', 'onboarding', 'left'], true) ? input('status') : 'active',
        ];
        // Bezüge nur innerhalb der eigenen Firma, Vorgesetzte nie man selbst
        foreach (['department_id' => 'hr_departments', 'location_id' => 'hr_locations', 'manager_id' => 'hr_employees'] as $k => $table) {
            if ($base[$k] && (int)Db::value("SELECT company_id FROM $table WHERE id = ?", [$base[$k]]) !== (int)$u['company_id']) {
                $base[$k] = null;
            }
        }
        if ($id && $base['manager_id'] === $id) {
            $base['manager_id'] = null;
        }
        if ($id && $base['manager_id'] && in_array($base['manager_id'], Team::reports($id), true)) {
            flash(t('employee.manager_cycle'), 'error');
            $this->back('/employees/' . $id . '/edit');
        }
        $fields = [];
        foreach (array_keys(Employees::FIELDS) as $k) {
            if (array_key_exists('f_' . $k, $_POST)) {
                $fields[$k] = input('f_' . $k);
            }
        }
        $contract = [];
        if (input_date('c_start_date')) {
            $contract = [
                'start_date' => input_date('c_start_date'), 'end_date' => input_date('c_end_date'), 'probation_end' => input_date('c_probation_end'),
                'weekly_hours' => max(0, min(60, (float)str_replace(',', '.', input('c_weekly_hours', '40')))),
                'vacation_days' => max(0, min(60, (float)str_replace(',', '.', input('c_vacation_days', '30')))),
                'work_model' => in_array(input('c_work_model'), ['fulltime', 'parttime', 'minijob', 'working_student'], true) ? input('c_work_model') : 'fulltime',
                'cost_center' => input('c_cost_center') ?: null,
            ];
        }
        $newId = Employees::save($id, $base, $fields, $contract, $u);
        flash(t('employee.saved'));
        redirect('/employees/' . $newId);
    }
}
