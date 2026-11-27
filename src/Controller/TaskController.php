<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\View;
use Meridian\Domain\Team;
use Meridian\Domain\TimeClock;

final class TaskController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $emp = $this->employee();
        $assignable = [];
        $teamTasks = [];
        if (can('tasks.assign')) {
            $ids = Team::visibleEmployeeIds($u);
            $assignable = $ids === null
                ? Db::all("SELECT id, first_name, last_name FROM hr_employees WHERE company_id = ? AND status <> 'left' ORDER BY last_name", [$u['company_id']])
                : ($ids ? Db::all('SELECT id, first_name, last_name FROM hr_employees WHERE id IN (' . Db::in($ids) . ') ORDER BY last_name', $ids) : []);
            $reports = $emp ? Team::reports((int)$emp['id']) : [];
            if ($reports) {
                $teamTasks = Db::all("SELECT t.*, e.first_name, e.last_name FROM hr_tasks t JOIN hr_employees e ON e.id = t.assignee_id
                                       WHERE t.assignee_id IN (" . Db::in($reports) . ") AND t.status <> 'done' ORDER BY e.last_name, t.due_date", $reports);
            }
        }
        $open = $emp ? TimeClock::openEntry((int)$emp['id']) : null;
        View::render('tasks', [
            'title' => t('nav.tasks'),
            'mine' => $emp ? Db::all('SELECT * FROM hr_tasks WHERE assignee_id = ? ORDER BY status = \'done\', due_date', [$emp['id']]) : [],
            'currentTaskId' => $open['task_id'] ?? null,
            'clockedIn' => (bool)$open,
            'assignable' => $assignable,
            'teamTasks' => $teamTasks,
            'emp' => $emp,
        ]);
    }

    public function store(): void
    {
        $u = $this->user();
        $emp = $this->employee();
        $title = mb_substr(input('title'), 0, 190);
        $assignee = (int)input('assignee_id') ?: (int)($emp['id'] ?? 0);
        if ($title === '' || !$assignee) {
            flash(t('task.invalid'), 'error');
            $this->back('/tasks');
        }
        $self = $emp && $assignee === (int)$emp['id'];
        if (!$self && !(can('tasks.assign') && Team::canSee($u, $assignee))) {
            require_cap('__never__');
        }
        $id = Db::insert('hr_tasks', ['company_id' => $u['company_id'], 'assignee_id' => $assignee, 'created_by' => $u['id'], 'title' => $title,
            'project' => mb_substr(input('project'), 0, 120) ?: null, 'status' => 'open', 'due_date' => input_date('due_date'),
            'created_at' => now(), 'updated_at' => now()]);
        Audit::log('task.created', 'task', $id, ['assignee' => $assignee]);
        flash(t('task.created'));
        $this->back('/tasks');
    }

    public function status(int $id): void
    {
        $u = $this->user();
        $task = Db::one('SELECT * FROM hr_tasks WHERE id = ? AND company_id = ?', [$id, $u['company_id']]);
        $emp = $this->employee();
        if (!$task || !(($emp && (int)$task['assignee_id'] === (int)$emp['id']) || (int)$task['created_by'] === (int)$u['id'])) {
            $this->notFound();
        }
        $status = input('status');
        if (in_array($status, ['open', 'in_progress', 'done'], true)) {
            Db::update('hr_tasks', ['status' => $status, 'updated_at' => now()], ['id' => $id]);
            if ($status === 'done' && $emp) {
                $open = TimeClock::openEntry((int)$emp['id']);
                if ($open && (int)$open['task_id'] === $id) {
                    TimeClock::setTask($emp, null);
                }
            }
        }
        if (input('current') === '1' && $emp && (int)$task['assignee_id'] === (int)$emp['id']) {
            TimeClock::setTask($emp, $id);
        }
        $this->back('/tasks');
    }
}
