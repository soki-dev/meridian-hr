<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\View;
use Meridian\Domain\Onboarding;
use Meridian\Domain\Team;

final class OnboardingController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $rows = Db::all("SELECT p.*, e.first_name, e.last_name, e.job_title, d.name AS department, b.first_name AS buddy_first, b.last_name AS buddy_last
                           FROM hr_processes p JOIN hr_employees e ON e.id = p.employee_id LEFT JOIN hr_departments d ON d.id = e.department_id
                           LEFT JOIN hr_employees b ON b.id = p.buddy_id
                          WHERE p.company_id = ? ORDER BY p.status = 'open' DESC, p.key_date", [$u['company_id']]);
        $rows = array_values(array_filter($rows, fn($p) => Onboarding::canView($p, $u)));
        foreach ($rows as &$p) {
            $p['progress'] = Onboarding::progress((int)$p['id']);
        }
        unset($p);
        View::render('onboarding/index', [
            'title' => t('nav.onboarding'), 'processes' => $rows, 'myTasks' => Onboarding::myTasks($u),
            'employees' => can('onboarding.manage') ? Db::all("SELECT id, first_name, last_name, status, entry_date FROM hr_employees WHERE company_id = ? AND status <> 'left' ORDER BY last_name", [$u['company_id']]) : [],
            'templates' => can('onboarding.manage') ? Db::all('SELECT id, kind, name FROM hr_checklist_templates WHERE company_id = ? ORDER BY kind, name', [$u['company_id']]) : [],
        ]);
    }

    public function show(int $id): void
    {
        $u = $this->user();
        $p = Db::one('SELECT p.*, e.first_name, e.last_name, e.job_title, e.manager_id, e.entry_date, e.exit_date, b.first_name AS buddy_first, b.last_name AS buddy_last
                        FROM hr_processes p JOIN hr_employees e ON e.id = p.employee_id LEFT JOIN hr_employees b ON b.id = p.buddy_id WHERE p.id = ?', [$id]);
        if (!$p || !Onboarding::canView($p, $u)) {
            $this->notFound();
        }
        $tasks = Db::all('SELECT t.*, u.email AS done_email FROM hr_process_tasks t LEFT JOIN hr_users u ON u.id = t.done_by WHERE t.process_id = ? ORDER BY t.due_date, t.sort', [$id]);
        foreach ($tasks as &$t) {
            $t['can'] = $p['status'] === 'open' && Onboarding::canComplete($t, $p, $u);
        }
        unset($t);
        View::render('onboarding/show', [
            'title' => t('process.' . $p['kind']) . ': ' . $p['first_name'] . ' ' . $p['last_name'], 'p' => $p, 'tasks' => $tasks,
            'progress' => Onboarding::progress($id),
            'assets' => Db::all('SELECT * FROM hr_assets WHERE employee_id = ?', [$p['employee_id']]),
            'remaining' => $p['kind'] === 'offboarding' ? \Meridian\Domain\VacationCalculator::balance((int)$p['employee_id'], (int)gmdate('Y')) : null,
        ]);
    }

    public function start(): void
    {
        require_cap('onboarding.manage');
        $u = $this->user();
        $empId = (int)input('employee_id');
        $kind = input('kind');
        $date = input_date('key_date');
        if (!$date || !Team::canSee($u, $empId)) {
            flash(t('process.invalid'), 'error');
            redirect('/onboarding');
        }
        $tpl = (int)input('template_id') ?: null;
        if ($tpl && !Db::value('SELECT id FROM hr_checklist_templates WHERE id = ? AND company_id = ? AND kind = ?', [$tpl, $u['company_id'], $kind])) {
            $tpl = null;
        }
        if (!$tpl) {
            $e = Db::one('SELECT department_id, location_id FROM hr_employees WHERE id = ?', [$empId]);
            $tpl = Onboarding::matchingTemplate((int)$u['company_id'], $kind, $e['department_id'] ? (int)$e['department_id'] : null, $e['location_id'] ? (int)$e['location_id'] : null);
        }
        try {
            $buddy = (int)input('buddy_id') ?: null;
            $id = Onboarding::start($empId, $kind, $tpl, $date, $buddy && $buddy !== $empId ? $buddy : null, $u);
            redirect('/onboarding/' . $id);
        } catch (\DomainException $e) {
            $this->domainError($e);
            redirect('/onboarding');
        }
    }

    public function toggle(int $id): void
    {
        try {
            Onboarding::toggle($id, $this->user());
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        $this->back('/onboarding');
    }

    public function cancel(int $id): void
    {
        require_cap('onboarding.manage');
        Db::update('hr_processes', ['status' => 'cancelled'], ['id' => $id, 'company_id' => $this->user()['company_id']]);
        Audit::log('process.cancelled', 'process', $id);
        redirect('/onboarding');
    }

    public function addTask(int $id): void
    {
        require_cap('onboarding.manage');
        $p = Db::one("SELECT * FROM hr_processes WHERE id = ? AND company_id = ? AND status = 'open'", [$id, $this->user()['company_id']]);
        if (!$p || input('title') === '') {
            $this->notFound();
        }
        Db::insert('hr_process_tasks', ['process_id' => $id, 'title' => mb_substr(input('title'), 0, 190),
            'responsible' => in_array(input('responsible'), Onboarding::RESPONSIBLE, true) ? input('responsible') : 'hr',
            'due_date' => input_date('due_date') ?? $p['key_date'], 'sort' => 999]);
        redirect('/onboarding/' . $id);
    }

    public function templates(): void
    {
        require_cap('onboarding.manage');
        $u = $this->user();
        $tpls = Db::all('SELECT t.*, d.name AS department, l.name AS location FROM hr_checklist_templates t LEFT JOIN hr_departments d ON d.id = t.department_id
                          LEFT JOIN hr_locations l ON l.id = t.location_id WHERE t.company_id = ? ORDER BY t.kind, t.name', [$u['company_id']]);
        foreach ($tpls as &$t) {
            $t['items'] = Db::all('SELECT * FROM hr_checklist_items WHERE template_id = ? ORDER BY due_offset_days, sort', [$t['id']]);
        }
        unset($t);
        View::render('onboarding/templates', ['title' => t('onboarding.templates'), 'templates' => $tpls,
            'departments' => Db::all('SELECT id, name FROM hr_departments WHERE company_id = ? ORDER BY name', [$u['company_id']]),
            'locations' => Db::all('SELECT id, name FROM hr_locations WHERE company_id = ? ORDER BY name', [$u['company_id']])]);
    }

    public function saveTemplate(): void
    {
        require_cap('onboarding.manage');
        $u = $this->user();
        $id = (int)input('id');
        $data = ['name' => mb_substr(input('name'), 0, 190), 'kind' => in_array(input('kind'), Onboarding::KINDS, true) ? input('kind') : 'onboarding',
            'department_id' => (int)input('department_id') ?: null, 'location_id' => (int)input('location_id') ?: null];
        if ($data['name'] === '') {
            flash(t('admin.invalid'), 'error');
            redirect('/onboarding/templates');
        }
        if ($id) {
            Db::update('hr_checklist_templates', $data, ['id' => $id, 'company_id' => $u['company_id']]);
        } else {
            $id = Db::insert('hr_checklist_templates', $data + ['company_id' => $u['company_id']]);
        }
        if (input('item_title') !== '') {
            Db::insert('hr_checklist_items', ['template_id' => $id, 'title' => mb_substr(input('item_title'), 0, 190),
                'responsible' => in_array(input('item_responsible'), Onboarding::RESPONSIBLE, true) ? input('item_responsible') : 'hr',
                'due_offset_days' => max(-365, min(365, (int)input('item_offset'))), 'sort' => 999]);
        }
        Audit::log('checklist.saved', 'checklist', $id);
        flash(t('admin.saved'));
        redirect('/onboarding/templates#tpl-' . $id);
    }

    public function deleteItem(int $id): void
    {
        require_cap('onboarding.manage');
        Db::run('DELETE FROM hr_checklist_items WHERE id = ? AND template_id IN (SELECT id FROM hr_checklist_templates WHERE company_id = ?)', [$id, $this->user()['company_id']]);
        redirect('/onboarding/templates');
    }
}
