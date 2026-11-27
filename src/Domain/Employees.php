<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Audit;
use Meridian\Core\Crypto;
use Meridian\Core\Db;

final class Employees
{
    /** Verschlüsselte Felder; 'sensitive' = nur HR-Leitung. */
    public const FIELDS = [
        'birth_date'        => ['sensitive' => false],
        'private_address'   => ['sensitive' => false],
        'emergency_contact' => ['sensitive' => false],
        'iban'              => ['sensitive' => true],
        'tax_id'            => ['sensitive' => true],
        'social_security'   => ['sensitive' => true],
        'salary_annual'     => ['sensitive' => true],
    ];

    public const BASE = ['personnel_no', 'first_name', 'last_name', 'email', 'phone', 'job_title', 'department_id',
        'location_id', 'manager_id', 'languages', 'entry_date', 'exit_date', 'status'];

    public static function find(int $id, int $companyId): ?array
    {
        return Db::one(
            'SELECT e.*, d.name AS department, d.color AS department_color, l.name AS location, l.timezone,
                    m.first_name AS manager_first, m.last_name AS manager_last
               FROM hr_employees e
               LEFT JOIN hr_departments d ON d.id = e.department_id
               LEFT JOIN hr_locations l ON l.id = e.location_id
               LEFT JOIN hr_employees m ON m.id = e.manager_id
              WHERE e.id = ? AND e.company_id = ?', [$id, $companyId]);
    }

    /** Geschützte Felder lesen, die der Benutzer sehen darf. Jeder Zugriff wird protokolliert. */
    public static function fields(int $employeeId, array $user): array
    {
        $own = (int)$user['employee_id'] === $employeeId;
        $hr = Permissions::can($user['role'], 'employees.view_all');
        $sensitive = Permissions::can($user['role'], 'employees.sensitive');
        $allowed = [];
        foreach (self::FIELDS as $key => $def) {
            if ($own || ($hr && (!$def['sensitive'] || $sensitive))) {
                $allowed[] = $key;
            }
        }
        if (!$allowed) {
            return [];
        }
        $rows = Db::all('SELECT field_key, value_enc FROM hr_employee_fields WHERE employee_id = ? AND field_key IN (' . Db::in($allowed) . ')',
            array_merge([$employeeId], $allowed));
        $out = array_fill_keys($allowed, '');
        foreach ($rows as $r) {
            $out[$r['field_key']] = Crypto::decrypt($r['value_enc']) ?? '';
        }
        if (!$own) {
            Audit::access($employeeId, 'fields:' . implode(',', $allowed));
        }
        return $out;
    }

    public static function setField(int $employeeId, string $key, string $value): void
    {
        if (!isset(self::FIELDS[$key])) {
            throw new \InvalidArgumentException($key);
        }
        Db::run('DELETE FROM hr_employee_fields WHERE employee_id = ? AND field_key = ?', [$employeeId, $key]);
        if ($value !== '') {
            Db::insert('hr_employee_fields', ['employee_id' => $employeeId, 'field_key' => $key,
                'value_enc' => Crypto::encrypt($value), 'updated_at' => now()]);
        }
    }

    /** Stammdaten speichern; protokolliert geänderte Felder (bei geschützten Feldern ohne Werte). */
    public static function save(?int $id, array $base, array $fields, array $contract, array $user): int
    {
        return Db::tx(function () use ($id, $base, $fields, $contract, $user) {
            $base = array_intersect_key($base, array_flip(self::BASE));
            $changes = [];
            if ($id) {
                $old = Db::one('SELECT * FROM hr_employees WHERE id = ? AND company_id = ?', [$id, $user['company_id']]);
                if (!$old) {
                    throw new \DomainException('error.not_found');
                }
                foreach ($base as $k => $v) {
                    if ((string)$old[$k] !== (string)$v) {
                        $changes[$k] = ['from' => $old[$k], 'to' => $v];
                    }
                }
                Db::update('hr_employees', $base + ['updated_at' => now()], ['id' => $id]);
            } else {
                $id = Db::insert('hr_employees', $base + ['company_id' => (int)$user['company_id'], 'created_at' => now(), 'updated_at' => now()]);
                $changes['created'] = true;
            }
            $sensitive = Permissions::can($user['role'], 'employees.sensitive');
            foreach ($fields as $k => $v) {
                if (!isset(self::FIELDS[$k]) || (self::FIELDS[$k]['sensitive'] && !$sensitive)) {
                    continue;
                }
                self::setField($id, $k, $v);
                $changes['field:' . $k] = 'geändert';
            }
            if ($contract) {
                $current = Db::one('SELECT * FROM hr_contracts WHERE employee_id = ? ORDER BY start_date DESC, id DESC LIMIT 1', [$id]);
                $contract = array_intersect_key($contract, array_flip(['start_date', 'end_date', 'probation_end', 'weekly_hours', 'vacation_days', 'work_model', 'cost_center']));
                if ($current) {
                    $diff = array_filter($contract, fn($v, $k) => (string)$current[$k] !== (string)$v, ARRAY_FILTER_USE_BOTH);
                    if ($diff) {
                        Db::update('hr_contracts', $diff, ['id' => $current['id']]);
                        $changes['contract'] = array_keys($diff);
                    }
                } elseif (!empty($contract['start_date'])) {
                    Db::insert('hr_contracts', $contract + ['employee_id' => $id, 'created_at' => now()]);
                    $changes['contract'] = 'angelegt';
                }
            }
            if ($changes) {
                Audit::log(isset($changes['created']) ? 'employee.created' : 'employee.updated', 'employee', $id, $changes, $user);
            }
            return $id;
        });
    }

    /** Auskunft nach Art. 15 DSGVO: alle eigenen Daten als Array. */
    public static function export(int $employeeId, array $user): array
    {
        $emp = self::find($employeeId, (int)$user['company_id']);
        return [
            'exported_at' => gmdate('c'),
            'stammdaten' => $emp,
            'geschuetzte_felder' => self::fields($employeeId, $user),
            'vertraege' => Db::all('SELECT * FROM hr_contracts WHERE employee_id = ?', [$employeeId]),
            'zeiten' => Db::all('SELECT * FROM hr_time_entries WHERE employee_id = ? ORDER BY started_at', [$employeeId]),
            'pausen' => Db::all('SELECT b.* FROM hr_breaks b JOIN hr_time_entries t ON t.id = b.time_entry_id WHERE t.employee_id = ?', [$employeeId]),
            'korrekturen' => Db::all('SELECT * FROM hr_time_corrections WHERE employee_id = ?', [$employeeId]),
            'abwesenheiten' => Db::all('SELECT * FROM hr_absences WHERE employee_id = ?', [$employeeId]),
            'aufgaben' => Db::all('SELECT * FROM hr_tasks WHERE assignee_id = ?', [$employeeId]),
            'aktuelle_sichtbarkeit' => Db::one('SELECT status, location_id, city, task_label, updated_at FROM hr_presence WHERE employee_id = ?', [$employeeId]),
            'zugriffe_auf_meine_akte' => Db::all(
                'SELECT a.area, a.created_at, u.role FROM hr_access_log a JOIN hr_users u ON u.id = a.user_id WHERE a.employee_id = ? ORDER BY a.created_at DESC',
                [$employeeId]),
        ];
    }
}
