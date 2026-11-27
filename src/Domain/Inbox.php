<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;

/** Offene Anträge, die der Benutzer freigeben darf. */
final class Inbox
{
    public static function absences(array $user): array
    {
        $ids = self::approvableIds($user, 'absences');
        if ($ids === []) {
            return [];
        }
        [$scope, $params] = self::scope($ids, $user);
        $statuses = Permissions::can($user['role'], 'absences.approve_all') ? "('pending','pending_hr')" : "('pending')";
        return Db::all(
            "SELECT a.*, t.name_de, t.name_en, t.is_sensitive, t.color, e.first_name, e.last_name
               FROM hr_absences a JOIN hr_absence_types t ON t.id = a.type_id JOIN hr_employees e ON e.id = a.employee_id
              WHERE e.company_id = ? AND a.status IN $statuses $scope ORDER BY a.start_date",
            array_merge([(int)$user['company_id']], $params));
    }

    public static function corrections(array $user): array
    {
        $ids = self::approvableIds($user, 'time');
        if ($ids === []) {
            return [];
        }
        [$scope, $params] = self::scope($ids, $user);
        return Db::all(
            "SELECT c.*, e.first_name, e.last_name, t.started_at AS old_start, t.ended_at AS old_end, l.timezone
               FROM hr_time_corrections c JOIN hr_employees e ON e.id = c.employee_id
               LEFT JOIN hr_time_entries t ON t.id = c.time_entry_id LEFT JOIN hr_locations l ON l.id = e.location_id
              WHERE e.company_id = ? AND c.status = 'pending' $scope ORDER BY c.created_at",
            array_merge([(int)$user['company_id']], $params));
    }

    public static function trips(array $user): array
    {
        $ids = self::approvableIds($user, 'trips');
        if ($ids === []) {
            return [];
        }
        [$scope, $params] = self::scope($ids, $user);
        return Db::all("SELECT t.*, e.first_name, e.last_name FROM hr_trips t JOIN hr_employees e ON e.id = t.employee_id
                         WHERE e.company_id = ? AND t.status = 'pending' $scope ORDER BY t.start_date", array_merge([(int)$user['company_id']], $params));
    }

    public static function expenses(array $user): array
    {
        $ids = self::approvableIds($user, 'expenses');
        if ($ids === []) {
            return [];
        }
        [$scope, $params] = self::scope($ids, $user);
        return Db::all("SELECT r.*, e.first_name, e.last_name FROM hr_expense_reports r JOIN hr_employees e ON e.id = r.employee_id
                         WHERE e.company_id = ? AND r.status = 'submitted' $scope ORDER BY r.submitted_at", array_merge([(int)$user['company_id']], $params));
    }

    public static function jobs(array $user): array
    {
        if (!Permissions::can($user['role'], 'jobs.approve')) {
            return [];
        }
        return Db::all("SELECT j.*, d.name AS department, l.name AS location, u.email AS requester FROM hr_jobs j
                          LEFT JOIN hr_departments d ON d.id = j.department_id LEFT JOIN hr_locations l ON l.id = j.location_id
                          LEFT JOIN hr_users u ON u.id = j.requested_by
                         WHERE j.company_id = ? AND j.status = 'pending' ORDER BY j.updated_at", [(int)$user['company_id']]);
    }

    public static function count(array $user): int
    {
        return count(self::absences($user)) + count(self::corrections($user)) + count(self::trips($user)) + count(self::jobs($user)) + count(self::expenses($user));
    }

    /** @return int[]|null null = alle außer sich selbst */
    private static function approvableIds(array $user, string $area): ?array
    {
        if (Permissions::can($user['role'], "$area.approve_all")) {
            return null;
        }
        if (Permissions::can($user['role'], "$area.approve_team") && $user['employee_id']) {
            return Team::reports((int)$user['employee_id']);
        }
        return [];
    }

    private static function scope(?array $ids, array $user): array
    {
        if ($ids === null) {
            return [' AND e.id <> ?', [(int)($user['employee_id'] ?? 0)]];
        }
        return [' AND e.id IN (' . Db::in($ids) . ')', $ids];
    }
}
