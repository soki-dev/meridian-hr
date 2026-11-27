<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;

/** Sichtbarkeit von Personen je nach Rolle (Team = direkte und indirekte Unterstellte). */
final class Team
{
    /** @return int[] alle Unterstellten (rekursiv) einer Führungskraft */
    public static function reports(int $managerEmployeeId): array
    {
        $result = [];
        $queue = [$managerEmployeeId];
        while ($queue) {
            $ids = Db::all('SELECT id FROM hr_employees WHERE manager_id IN (' . Db::in($queue) . ") AND status <> 'left'", $queue);
            $queue = [];
            foreach ($ids as $r) {
                $id = (int)$r['id'];
                if (!isset($result[$id]) && $id !== $managerEmployeeId) {
                    $result[$id] = true;
                    $queue[] = $id;
                }
            }
        }
        return array_keys($result);
    }

    /**
     * Welche Personalakten darf der Benutzer sehen?
     * @return int[]|null null = alle der Firma
     */
    public static function visibleEmployeeIds(array $user): ?array
    {
        if (Permissions::can($user['role'], 'employees.view_all')) {
            return null;
        }
        $own = $user['employee_id'] ? [(int)$user['employee_id']] : [];
        if (Permissions::can($user['role'], 'employees.view_team') && $user['employee_id']) {
            return array_merge($own, self::reports((int)$user['employee_id']));
        }
        return $own;
    }

    public static function canSee(array $user, int $employeeId): bool
    {
        $emp = Db::one('SELECT company_id FROM hr_employees WHERE id = ?', [$employeeId]);
        if (!$emp || (int)$emp['company_id'] !== (int)$user['company_id']) {
            return false;
        }
        $ids = self::visibleEmployeeIds($user);
        return $ids === null || in_array($employeeId, $ids, true);
    }

    /** Darf der Benutzer Anträge dieser Person freigeben? (nie die eigenen) */
    public static function canApprove(array $user, int $employeeId, string $area): bool
    {
        if ((int)$user['employee_id'] === $employeeId) {
            return false;
        }
        if (Permissions::can($user['role'], "$area.approve_all")) {
            return self::canSeeCompany($user, $employeeId);
        }
        return Permissions::can($user['role'], "$area.approve_team") && $user['employee_id']
            && in_array($employeeId, self::reports((int)$user['employee_id']), true);
    }

    private static function canSeeCompany(array $user, int $employeeId): bool
    {
        return (int)Db::value('SELECT company_id FROM hr_employees WHERE id = ?', [$employeeId]) === (int)$user['company_id'];
    }
}
