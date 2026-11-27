<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;

/** Fristen-Radar: Probezeitende, Befristungsende, Jubiläen in den nächsten Tagen. */
final class Deadlines
{
    public static function upcoming(array $user, int $days = 60): array
    {
        $ids = Team::visibleEmployeeIds($user);
        $scope = $ids === null ? '' : ' AND e.id IN (' . Db::in($ids) . ')';
        $params = $ids ?? [];
        $today = gmdate('Y-m-d');
        $until = gmdate('Y-m-d', strtotime("+$days days"));
        $out = [];

        $rows = Db::all(
            "SELECT e.id, e.first_name, e.last_name, e.entry_date, c.probation_end, c.end_date
               FROM hr_employees e LEFT JOIN hr_contracts c ON c.id = (SELECT MAX(c2.id) FROM hr_contracts c2 WHERE c2.employee_id = e.id)
              WHERE e.company_id = ? AND e.status <> 'left' $scope",
            array_merge([(int)$user['company_id']], $params));

        foreach ($rows as $r) {
            $name = $r['first_name'] . ' ' . $r['last_name'];
            if ($r['probation_end'] && $r['probation_end'] >= $today && $r['probation_end'] <= $until) {
                $out[] = ['date' => $r['probation_end'], 'kind' => 'probation', 'employee_id' => (int)$r['id'], 'name' => $name];
            }
            if ($r['end_date'] && $r['end_date'] >= $today && $r['end_date'] <= $until) {
                $out[] = ['date' => $r['end_date'], 'kind' => 'fixed_term', 'employee_id' => (int)$r['id'], 'name' => $name];
            }
            if ($r['entry_date']) {
                $years = (int)substr($today, 0, 4) - (int)substr($r['entry_date'], 0, 4);
                foreach ([$years, $years + 1] as $y) {
                    if ($y > 0 && $y % 5 === 0) {
                        $date = sprintf('%04d%s', (int)substr($r['entry_date'], 0, 4) + $y, substr($r['entry_date'], 4));
                        if ($date >= $today && $date <= $until) {
                            $out[] = ['date' => $date, 'kind' => 'anniversary', 'employee_id' => (int)$r['id'], 'name' => $name, 'years' => $y];
                        }
                    }
                }
            }
        }
        $qual = Db::all("SELECT q.employee_id, q.name, q.kind, q.valid_until, e.first_name, e.last_name FROM hr_qualifications q JOIN hr_employees e ON e.id = q.employee_id
                          WHERE e.company_id = ? AND e.status <> 'left' AND q.valid_until IS NOT NULL AND q.valid_until <= ? $scope",
            array_merge([(int)$user['company_id'], $until], $params));
        foreach ($qual as $q) {
            $out[] = ['date' => $q['valid_until'], 'kind' => $q['valid_until'] < $today ? 'qualification_expired' : ($q['kind'] === 'permit' ? 'permit' : 'qualification'),
                'employee_id' => (int)$q['employee_id'], 'name' => $q['first_name'] . ' ' . $q['last_name'], 'what' => $q['name']];
        }
        usort($out, fn($a, $b) => strcmp($a['date'], $b['date']));
        return $out;
    }
}
