<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\View;
use Meridian\Domain\Notify;
use Meridian\Domain\Performance;
use Meridian\Domain\Team;

final class PerformanceController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $emp = $this->employee();
        $eid = (int)($emp['id'] ?? 0);
        $team = $eid ? Db::all("SELECT id, first_name, last_name, job_title FROM hr_employees WHERE manager_id = ? AND status <> 'left' ORDER BY last_name", [$eid]) : [];
        $teamIds = array_map(fn($t) => (int)$t['id'], $team);
        $teamStats = [];
        foreach ($team as $t) {
            $teamStats[$t['id']] = [
                'last_review' => Db::value("SELECT MAX(completed_at) FROM hr_reviews WHERE employee_id = ? AND status IN ('completed','acknowledged')", [$t['id']]),
                'open_review' => Db::value("SELECT id FROM hr_reviews WHERE employee_id = ? AND status IN ('preparation','meeting') ORDER BY id DESC LIMIT 1", [$t['id']]),
                'goals' => Db::one("SELECT COUNT(*) AS n, AVG(progress) AS avg FROM hr_goals WHERE employee_id = ? AND status = 'active'", [$t['id']]),
                'last_1on1' => Db::value('SELECT MAX(meeting_date) FROM hr_one_on_ones WHERE employee_id = ?', [$t['id']]),
            ];
        }
        View::render('performance/index', [
            'title' => t('nav.performance'), 'emp' => $emp, 'team' => $team, 'teamStats' => $teamStats,
            'reviews' => $eid ? Db::all('SELECT r.*, m.first_name AS m_first, m.last_name AS m_last, e.first_name AS e_first, e.last_name AS e_last
                                           FROM hr_reviews r JOIN hr_employees m ON m.id = r.manager_id JOIN hr_employees e ON e.id = r.employee_id
                                          WHERE r.employee_id = ? OR r.manager_id = ? ORDER BY r.status IN (\'completed\',\'acknowledged\'), r.scheduled_at DESC LIMIT 30', [$eid, $eid]) : [],
            'goals' => $eid ? $this->goalsFor($eid) : [],
            'templates' => Db::all('SELECT id, name FROM hr_review_templates WHERE company_id = ? ORDER BY name', [$u['company_id']]),
            'period' => Performance::currentPeriod(),
            'kudos' => Db::all('SELECT k.*, f.first_name AS f_first, f.last_name AS f_last, t.first_name AS t_first, t.last_name AS t_last
                                  FROM hr_kudos k JOIN hr_employees f ON f.id = k.from_employee_id JOIN hr_employees t ON t.id = k.to_employee_id
                                 WHERE k.company_id = ? ORDER BY k.created_at DESC LIMIT 4', [$u['company_id']]),
            'teamIds' => $teamIds,
        ]);
    }

    private function goalsFor(int $employeeId): array
    {
        $goals = Db::all("SELECT * FROM hr_goals WHERE employee_id = ? ORDER BY status = 'active' DESC, period DESC, id", [$employeeId]);
        foreach ($goals as &$g) {
            $g['krs'] = Db::all('SELECT * FROM hr_key_results WHERE goal_id = ? ORDER BY id', [$g['id']]);
        }
        return $goals;
    }

    /** Ziele einer Person aus dem Team (für Führungskräfte/HR). */
    public function goals(): void
    {
        $u = $this->user();
        $eid = (int)input('employee');
        if (!$eid || !Performance::canSeeGoals($u, $eid)) {
            $this->notFound();
        }
        $e = Db::one('SELECT id, first_name, last_name FROM hr_employees WHERE id = ?', [$eid]);
        View::render('performance/goals', ['title' => t('perf.goals_of', ['name' => $e['first_name'] . ' ' . $e['last_name']]), 'e' => $e,
            'goals' => $this->goalsFor($eid), 'canEdit' => Performance::canEditGoals($u, $eid), 'period' => Performance::currentPeriod()]);
    }

    public function createReview(): void
    {
        try {
            $when = input_date('date') && preg_match('/^\d{2}:\d{2}$/', input('time'))
                ? (new \DateTimeImmutable(input_date('date') . ' ' . input('time'), new \DateTimeZone(user_tz())))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')
                : null;
            $id = Performance::createReview((int)input('employee_id'), (int)input('template_id') ?: null, input('title'), $when, $this->user());
            redirect('/reviews/' . $id);
        } catch (\DomainException $e) {
            $this->domainError($e);
            redirect('/performance');
        }
    }

    public function review(int $id): void
    {
        $u = $this->user();
        $r = Db::one('SELECT r.*, e.first_name AS e_first, e.last_name AS e_last, m.first_name AS m_first, m.last_name AS m_last
                        FROM hr_reviews r JOIN hr_employees e ON e.id = r.employee_id JOIN hr_employees m ON m.id = r.manager_id WHERE r.id = ?', [$id]);
        $role = $r ? Performance::reviewRole($r, $u) : null;
        if (!$role) {
            $this->notFound();
        }
        if ($role === 'hr') {
            Audit::access((int)$r['employee_id'], 'review');
        }
        $own = $role === 'employee' ? 'self' : 'manager';
        $other = $own === 'self' ? 'manager' : 'self';
        $done = in_array($r['status'], ['completed', 'acknowledged'], true);
        View::render('performance/review', [
            'title' => $r['title'] . ' · ' . $r['e_first'] . ' ' . $r['e_last'], 'r' => $r, 'role' => $role, 'done' => $done,
            'questions' => Performance::questions($r['questions']),
            'mine' => $role === 'hr' ? [] : (json_decode((string)$r[$own . '_answers'], true) ?: []),
            'mineShared' => $role !== 'hr' && (bool)$r[$own . '_shared_at'],
            'theirs' => ($role === 'hr' || $r[$other . '_shared_at']) ? (json_decode((string)$r[$other . '_answers'], true) ?: []) : null,
            'self' => ($role !== 'employee' && ($r['self_shared_at'] || $done)) || $role === 'employee' ? (json_decode((string)$r['self_answers'], true) ?: []) : null,
            'manager' => ($role !== 'manager' && ($r['manager_shared_at'] || $done)) || $role === 'manager' ? (json_decode((string)$r['manager_answers'], true) ?: []) : null,
            'goals' => Db::all('SELECT * FROM hr_goals WHERE employee_id = ? AND status = \'active\' ORDER BY id', [$r['employee_id']]),
        ]);
    }

    public function answers(int $id): void
    {
        try {
            Performance::saveAnswers($id, (array)($_POST['a'] ?? []), input('share') === '1', $this->user());
            flash(t(input('share') === '1' ? 'review.shared' : 'review.saved'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        redirect('/reviews/' . $id);
    }

    public function completeReview(int $id): void
    {
        try {
            Performance::complete($id, input('agreements'), $this->user());
            flash(t('review.completed'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        redirect('/reviews/' . $id);
    }

    public function acknowledge(int $id): void
    {
        try {
            Performance::acknowledge($id, input('comment'), $this->user());
            flash(t('review.acknowledged'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        redirect('/reviews/' . $id);
    }

    public function saveGoal(int $id = 0): void
    {
        $u = $this->user();
        if ($id) {
            $g = Db::one('SELECT * FROM hr_goals WHERE id = ? AND company_id = ?', [$id, $u['company_id']]);
            if (!$g || !Performance::canEditGoals($u, (int)$g['employee_id'])) {
                $this->notFound();
            }
            $upd = ['updated_at' => now()];
            if (input('progress') !== '') {
                $upd['progress'] = max(0, min(100, (int)input('progress')));
            }
            if (in_array(input('status'), ['active', 'done', 'dropped'], true)) {
                $upd['status'] = input('status');
            }
            if (input('kr_title') !== '') {
                Db::insert('hr_key_results', ['goal_id' => $id, 'title' => mb_substr(input('kr_title'), 0, 190),
                    'target' => max(0.01, (float)str_replace(',', '.', input('kr_target', '100'))), 'current_value' => 0, 'unit' => mb_substr(input('kr_unit'), 0, 20) ?: null]);
            }
            foreach ((array)($_POST['kr'] ?? []) as $krId => $val) {
                Db::run('UPDATE hr_key_results SET current_value = ? WHERE id = ? AND goal_id = ?', [(float)str_replace(',', '.', (string)$val), (int)$krId, $id]);
            }
            Db::update('hr_goals', $upd, ['id' => $id]);
            Performance::recalcGoal($id);
            $eid = (int)$g['employee_id'];
        } else {
            $eid = (int)input('employee_id') ?: (int)$u['employee_id'];
            if (!$eid || input('title') === '' || !Performance::canEditGoals($u, $eid)) {
                $this->notFound();
            }
            $id = Db::insert('hr_goals', ['company_id' => $u['company_id'], 'employee_id' => $eid, 'title' => mb_substr(input('title'), 0, 190),
                'description' => mb_substr(input('description'), 0, 2000) ?: null, 'period' => preg_match('/^\d{4}-(H[12]|Q[1-4])$/', input('period')) ? input('period') : Performance::currentPeriod(),
                'progress' => 0, 'status' => 'active', 'review_id' => (int)input('review_id') ?: null, 'created_by' => $u['id'], 'created_at' => now(), 'updated_at' => now()]);
            if ($eid !== (int)$u['employee_id']) {
                Notify::employee($eid, 'goal_added', ['title' => input('title')], '/performance');
            }
        }
        $this->back($eid === (int)$u['employee_id'] ? '/performance' : '/goals?employee=' . $eid);
    }

    public function oneOnOnes(): void
    {
        $u = $this->user();
        $me = (int)($u['employee_id'] ?? 0);
        $eid = (int)input('employee') ?: $me;
        $mgr = (int)Db::value('SELECT manager_id FROM hr_employees WHERE id = ?', [$eid]);
        if (!$me || !$mgr || !Performance::canOneOnOne($u, $eid, $mgr)) {
            $this->notFound();
        }
        $rows = Db::all('SELECT * FROM hr_one_on_ones WHERE employee_id = ? AND manager_id = ? ORDER BY meeting_date DESC LIMIT 30', [$eid, $mgr]);
        foreach ($rows as &$r) {
            $r['my_private'] = Performance::privateNote($r, $u);
        }
        unset($r);
        $names = Db::all('SELECT id, first_name, last_name FROM hr_employees WHERE id IN (?, ?)', [$eid, $mgr]);
        $by = array_column($names, null, 'id');
        View::render('performance/one_on_ones', ['title' => t('perf.one_on_ones') . ': ' . $by[$eid]['first_name'] . ' & ' . $by[$mgr]['first_name'],
            'rows' => $rows, 'eid' => $eid, 'mgr' => $mgr, 'edit' => (int)input('edit')]);
    }

    public function saveOneOnOne(): void
    {
        $u = $this->user();
        $eid = (int)input('employee_id');
        $mgr = (int)Db::value('SELECT manager_id FROM hr_employees WHERE id = ?', [$eid]);
        if (!$mgr || !Performance::canOneOnOne($u, $eid, $mgr)) {
            $this->notFound();
        }
        $id = (int)input('id');
        $data = ['meeting_date' => input_date('meeting_date') ?? gmdate('Y-m-d'), 'shared_notes' => mb_substr(input('shared_notes'), 0, 10000) ?: null,
            'action_items' => mb_substr(input('action_items'), 0, 5000) ?: null, 'updated_at' => now()];
        if ($id) {
            $row = Db::one('SELECT * FROM hr_one_on_ones WHERE id = ? AND employee_id = ? AND manager_id = ?', [$id, $eid, $mgr]);
            if (!$row) {
                $this->notFound();
            }
            $data['private_notes'] = Performance::withPrivateNote($row['private_notes'], $u, input('private_notes'));
            Db::update('hr_one_on_ones', $data, ['id' => $id]);
        } else {
            $data += ['company_id' => $u['company_id'], 'employee_id' => $eid, 'manager_id' => $mgr, 'created_by' => $u['id'], 'created_at' => now(),
                'private_notes' => Performance::withPrivateNote(null, $u, input('private_notes'))];
            Db::insert('hr_one_on_ones', $data);
        }
        flash(t('admin.saved'));
        redirect('/one-on-ones?employee=' . $eid);
    }

    public function kudos(): void
    {
        $u = $this->user();
        $rows = Db::all('SELECT k.*, f.first_name AS f_first, f.last_name AS f_last, t.first_name AS t_first, t.last_name AS t_last,
                                (SELECT COUNT(*) FROM hr_kudos_reactions r WHERE r.kudos_id = k.id) AS likes,
                                (SELECT COUNT(*) FROM hr_kudos_reactions r WHERE r.kudos_id = k.id AND r.employee_id = ?) AS liked
                           FROM hr_kudos k JOIN hr_employees f ON f.id = k.from_employee_id JOIN hr_employees t ON t.id = k.to_employee_id
                          WHERE k.company_id = ? ORDER BY k.created_at DESC LIMIT 60', [(int)($u['employee_id'] ?? 0), $u['company_id']]);
        View::render('performance/kudos', ['title' => t('perf.kudos'), 'rows' => $rows,
            'colleagues' => Db::all("SELECT id, first_name, last_name FROM hr_employees WHERE company_id = ? AND status <> 'left' AND id <> ? ORDER BY last_name", [$u['company_id'], (int)($u['employee_id'] ?? 0)])]);
    }

    public function sendKudos(): void
    {
        $emp = $this->requireEmployee();
        $to = (int)input('to_employee_id');
        if ($to === (int)$emp['id'] || trim(input('message')) === '' || (int)Db::value('SELECT company_id FROM hr_employees WHERE id = ?', [$to]) !== (int)$emp['company_id']) {
            flash(t('kudos.invalid'), 'error');
            redirect('/kudos');
        }
        Db::insert('hr_kudos', ['company_id' => $emp['company_id'], 'from_employee_id' => $emp['id'], 'to_employee_id' => $to,
            'value_tag' => in_array(input('value_tag'), Performance::KUDOS_TAGS, true) ? input('value_tag') : null,
            'message' => mb_substr(trim(input('message')), 0, 500), 'created_at' => now()]);
        Notify::employee($to, 'kudos', ['from' => $emp['first_name']], '/kudos');
        flash(t('kudos.sent'));
        redirect('/kudos');
    }

    public function react(int $id): void
    {
        $emp = $this->requireEmployee();
        if (Db::value('SELECT 1 FROM hr_kudos_reactions WHERE kudos_id = ? AND employee_id = ?', [$id, $emp['id']])) {
            Db::run('DELETE FROM hr_kudos_reactions WHERE kudos_id = ? AND employee_id = ?', [$id, $emp['id']]);
        } elseif ((int)Db::value('SELECT company_id FROM hr_kudos WHERE id = ?', [$id]) === (int)$emp['company_id']) {
            Db::insert('hr_kudos_reactions', ['kudos_id' => $id, 'employee_id' => $emp['id']]);
        }
        redirect('/kudos#k' . $id);
    }

    public function templates(): void
    {
        require_cap('employees.edit');
        $u = $this->user();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (input('name') !== '' && input('questions') !== '') {
                $id = (int)input('id');
                $data = ['name' => mb_substr(input('name'), 0, 190), 'questions' => mb_substr(input('questions'), 0, 10000)];
                $id ? Db::update('hr_review_templates', $data, ['id' => $id, 'company_id' => $u['company_id']])
                    : Db::insert('hr_review_templates', $data + ['company_id' => $u['company_id'], 'created_at' => now()]);
                flash(t('admin.saved'));
            }
            redirect('/reviews/templates');
        }
        View::render('performance/templates', ['title' => t('perf.templates'),
            'templates' => Db::all('SELECT * FROM hr_review_templates WHERE company_id = ? ORDER BY name', [$u['company_id']])]);
    }
}
