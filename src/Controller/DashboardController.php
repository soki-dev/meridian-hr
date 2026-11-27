<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Db;
use Meridian\Core\View;
use Meridian\Domain\Deadlines;
use Meridian\Domain\Inbox;
use Meridian\Domain\TimeClock;
use Meridian\Domain\VacationCalculator;

final class DashboardController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $emp = $this->employee();
        $data = ['emp' => $emp, 'open' => null, 'onBreak' => false, 'balance' => null, 'tasks' => [], 'today' => null];
        if ($emp) {
            $open = TimeClock::openEntry((int)$emp['id']);
            $data['open'] = $open;
            $data['onBreak'] = $open && TimeClock::openBreak((int)$open['id']);
            $data['balance'] = VacationCalculator::balance((int)$emp['id'], (int)gmdate('Y'));
            $data['tasks'] = Db::all("SELECT * FROM hr_tasks WHERE assignee_id = ? AND status <> 'done' ORDER BY due_date LIMIT 5", [$emp['id']]);
            $data['today'] = TimeClock::daySummary((int)$emp['id'], (new \DateTimeImmutable('now', new \DateTimeZone(user_tz())))->format('Y-m-d'), user_tz());
            $data['presence'] = Db::one('SELECT p.*, l.name AS location FROM hr_presence p LEFT JOIN hr_locations l ON l.id = p.location_id WHERE p.employee_id = ?', [$emp['id']]);
        }
        $data['inboxCount'] = Inbox::count($u);
        $data['processTasks'] = \Meridian\Domain\Onboarding::myTasks($u);
        $data['myProcess'] = $emp ? Db::one("SELECT * FROM hr_processes WHERE employee_id = ? AND status = 'open' ORDER BY created_at DESC LIMIT 1", [$emp['id']]) : null;
        $data['openPolicies'] = $emp ? Db::all('SELECT p.id, p.title FROM hr_policies p WHERE p.company_id = ? AND p.requires_ack = 1
            AND NOT EXISTS (SELECT 1 FROM hr_policy_acks a WHERE a.policy_id = p.id AND a.version = p.version AND a.employee_id = ?)', [$u['company_id'], $emp['id']]) : [];
        $data['nextTrip'] = $emp ? Db::one("SELECT * FROM hr_trips WHERE employee_id = ? AND status IN ('approved','pending') AND end_date >= ? ORDER BY start_date LIMIT 1", [$emp['id'], gmdate('Y-m-d')]) : null;
        $data['deadlines'] = (can('employees.view_all') || can('employees.view_team')) ? array_slice(Deadlines::upcoming($u), 0, 6) : [];
        $data['news'] = Db::all('SELECT n.*, l.name AS location FROM hr_news n LEFT JOIN hr_locations l ON l.id = n.location_id
                                  WHERE n.company_id = ? AND (n.location_id IS NULL OR n.location_id = ?) ORDER BY n.published_at DESC LIMIT 3',
            [$u['company_id'], $u['location_id'] ?? 0]);
        $data['stats'] = can('reports.view') || can('employees.view_all') ? [
            'headcount' => (int)Db::value("SELECT COUNT(*) FROM hr_employees WHERE company_id = ? AND status <> 'left'", [$u['company_id']]),
            'present' => (int)Db::value('SELECT COUNT(*) FROM hr_presence WHERE company_id = ?', [$u['company_id']]),
            'locations' => (int)Db::value('SELECT COUNT(*) FROM hr_locations WHERE company_id = ? AND active = 1', [$u['company_id']]),
            'travel' => (int)Db::value("SELECT COUNT(*) FROM hr_presence WHERE company_id = ? AND status = 'travel'", [$u['company_id']]),
        ] : null;
        View::render('dashboard', $data + ['title' => t('nav.dashboard')]);
    }
}
