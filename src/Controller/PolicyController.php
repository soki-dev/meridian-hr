<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\View;

/** Richtlinien mit Versionen und Lesebestätigung. */
final class PolicyController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $emp = (int)($u['employee_id'] ?? 0);
        $active = (int)Db::value("SELECT COUNT(*) FROM hr_employees WHERE company_id = ? AND status <> 'left'", [$u['company_id']]);
        $rows = Db::all('SELECT p.*, (SELECT acknowledged_at FROM hr_policy_acks a WHERE a.policy_id = p.id AND a.version = p.version AND a.employee_id = ?) AS my_ack,
                                (SELECT COUNT(*) FROM hr_policy_acks a WHERE a.policy_id = p.id AND a.version = p.version) AS acks
                           FROM hr_policies p WHERE p.company_id = ? ORDER BY p.published_at DESC', [$emp, $u['company_id']]);
        View::render('policies/index', ['title' => t('nav.policies'), 'policies' => $rows, 'active' => $active, 'emp' => $emp]);
    }

    public function show(int $id): void
    {
        $u = $this->user();
        $p = Db::one('SELECT * FROM hr_policies WHERE id = ? AND company_id = ?', [$id, $u['company_id']]);
        if (!$p) {
            $this->notFound();
        }
        $missing = [];
        if (can('policies.manage') && $p['requires_ack']) {
            $missing = Db::all("SELECT e.id, e.first_name, e.last_name, d.name AS department FROM hr_employees e LEFT JOIN hr_departments d ON d.id = e.department_id
                                 WHERE e.company_id = ? AND e.status <> 'left'
                                   AND NOT EXISTS (SELECT 1 FROM hr_policy_acks a WHERE a.policy_id = ? AND a.version = ? AND a.employee_id = e.id)
                                 ORDER BY d.name, e.last_name", [$u['company_id'], $id, $p['version']]);
        }
        View::render('policies/show', ['title' => $p['title'], 'p' => $p, 'missing' => $missing,
            'myAck' => $u['employee_id'] ? Db::value('SELECT acknowledged_at FROM hr_policy_acks WHERE policy_id = ? AND version = ? AND employee_id = ?', [$id, $p['version'], $u['employee_id']]) : null]);
    }

    public function ack(int $id): void
    {
        $emp = $this->requireEmployee();
        $p = Db::one('SELECT * FROM hr_policies WHERE id = ? AND company_id = ?', [$id, $emp['company_id']]);
        if (!$p) {
            $this->notFound();
        }
        if (!Db::value('SELECT 1 FROM hr_policy_acks WHERE policy_id = ? AND version = ? AND employee_id = ?', [$id, $p['version'], $emp['id']])) {
            Db::insert('hr_policy_acks', ['policy_id' => $id, 'version' => $p['version'], 'employee_id' => $emp['id'], 'acknowledged_at' => now()]);
            Audit::log('policy.acknowledged', 'policy', $id, ['version' => $p['version']]);
        }
        flash(t('policy.acknowledged'));
        redirect('/policies/' . $id);
    }

    /** Neue Richtlinie oder neue Version (neue Version = alle müssen erneut bestätigen). */
    public function store(): void
    {
        require_cap('policies.manage');
        $u = $this->user();
        if (input('title') === '' || input('body') === '') {
            flash(t('news.invalid'), 'error');
            redirect('/policies');
        }
        $id = (int)input('id');
        $data = ['title' => mb_substr(input('title'), 0, 190), 'body' => mb_substr(input('body'), 0, 50000),
            'requires_ack' => input('requires_ack') === '1' ? 1 : 0, 'published_at' => now(), 'author_id' => $u['id']];
        if ($id) {
            $old = Db::one('SELECT version FROM hr_policies WHERE id = ? AND company_id = ?', [$id, $u['company_id']]);
            if (!$old) {
                $this->notFound();
            }
            Db::update('hr_policies', $data + ['version' => (int)$old['version'] + 1], ['id' => $id]);
        } else {
            $id = Db::insert('hr_policies', $data + ['company_id' => $u['company_id'], 'version' => 1]);
        }
        Audit::log('policy.published', 'policy', $id);
        if ($data['requires_ack']) {
            foreach (Db::all("SELECT u.id FROM hr_users u JOIN hr_employees e ON e.id = u.employee_id WHERE u.company_id = ? AND u.active = 1 AND e.status <> 'left'", [$u['company_id']]) as $r) {
                \Meridian\Domain\Notify::user((int)$r['id'], 'policy_published', ['title' => $data['title']], '/policies/' . $id);
            }
        }
        flash(t('policy.published'));
        redirect('/policies/' . $id);
    }
}
