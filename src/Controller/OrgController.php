<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Db;
use Meridian\Core\View;
use Meridian\Domain\Team;

/** Organigramm – automatisch aus den Vorgesetzten-Beziehungen. Zeigt nur Name, Position, Abteilung. */
final class OrgController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $rows = Db::all("SELECT e.id, e.first_name, e.last_name, e.job_title, e.manager_id, e.status, d.name AS department, d.color, l.city
                           FROM hr_employees e LEFT JOIN hr_departments d ON d.id = e.department_id LEFT JOIN hr_locations l ON l.id = e.location_id
                          WHERE e.company_id = ? AND e.status <> 'left' ORDER BY e.last_name", [$u['company_id']]);
        $byManager = [];
        $ids = array_column($rows, 'id');
        foreach ($rows as $r) {
            $mgr = $r['manager_id'] && in_array($r['manager_id'], $ids) ? (int)$r['manager_id'] : 0;
            $byManager[$mgr][] = $r;
        }
        $visible = Team::visibleEmployeeIds($u);
        View::render('org', ['title' => t('nav.org'), 'wide' => true, 'tree' => $byManager, 'canOpen' => fn(int $id) => $visible === null || in_array($id, $visible, true),
            'focus' => (int)($u['employee_id'] ?? 0)]);
    }
}
