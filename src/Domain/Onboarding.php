<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Audit;
use Meridian\Core\Db;

/** On- und Offboarding als Checklisten mit verteilten Zuständigkeiten. */
final class Onboarding
{
    public const KINDS = ['onboarding', 'offboarding'];
    public const RESPONSIBLE = ['hr', 'it', 'lead', 'facility', 'employee', 'buddy'];

    /** Passendste Vorlage: Abteilung + Standort > Abteilung > Standort > allgemein. */
    public static function matchingTemplate(int $companyId, string $kind, ?int $deptId, ?int $locId): ?int
    {
        $rows = Db::all('SELECT id, department_id, location_id FROM hr_checklist_templates WHERE company_id = ? AND kind = ?', [$companyId, $kind]);
        $best = null;
        $bestScore = -1;
        foreach ($rows as $r) {
            if (($r['department_id'] && (int)$r['department_id'] !== $deptId) || ($r['location_id'] && (int)$r['location_id'] !== $locId)) {
                continue;
            }
            $score = ($r['department_id'] ? 2 : 0) + ($r['location_id'] ? 1 : 0);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = (int)$r['id'];
            }
        }
        return $best;
    }

    public static function start(int $employeeId, string $kind, ?int $templateId, string $keyDate, ?int $buddyId, array $user): int
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new \DomainException('error.forbidden');
        }
        $open = Db::value("SELECT id FROM hr_processes WHERE employee_id = ? AND kind = ? AND status = 'open'", [$employeeId, $kind]);
        if ($open) {
            throw new \DomainException('process.already_open');
        }
        return Db::tx(function () use ($employeeId, $kind, $templateId, $keyDate, $buddyId, $user) {
            $id = Db::insert('hr_processes', ['company_id' => (int)$user['company_id'], 'employee_id' => $employeeId, 'kind' => $kind,
                'template_id' => $templateId, 'key_date' => $keyDate, 'buddy_id' => $buddyId, 'status' => 'open',
                'created_by' => (int)$user['id'], 'created_at' => now()]);
            $items = $templateId ? Db::all('SELECT * FROM hr_checklist_items WHERE template_id = ? ORDER BY sort, id', [$templateId]) : [];
            $base = new \DateTimeImmutable($keyDate);
            foreach ($items as $i => $it) {
                Db::insert('hr_process_tasks', ['process_id' => $id, 'title' => $it['title'], 'responsible' => $it['responsible'],
                    'due_date' => $base->modify(($it['due_offset_days'] >= 0 ? '+' : '') . (int)$it['due_offset_days'] . ' days')->format('Y-m-d'),
                    'sort' => $i]);
            }
            if ($kind === 'offboarding') {
                // Ausgegebenes Equipment automatisch als Rückgabe-Aufgaben
                foreach (Db::all('SELECT label, serial_no FROM hr_assets WHERE employee_id = ?', [$employeeId]) as $k => $asset) {
                    Db::insert('hr_process_tasks', ['process_id' => $id, 'title' => 'Rückgabe: ' . $asset['label'] . ($asset['serial_no'] ? ' (' . $asset['serial_no'] . ')' : ''),
                        'responsible' => 'it', 'due_date' => $keyDate, 'sort' => 100 + $k]);
                }
                Db::update('hr_employees', ['exit_date' => $keyDate, 'updated_at' => now()], ['id' => $employeeId]);
            }
            Audit::log('process.started', 'process', $id, ['kind' => $kind, 'employee_id' => $employeeId], $user);
            return $id;
        });
    }

    /** Darf der Benutzer diese Aufgabe abhaken? */
    public static function canComplete(array $task, array $process, array $user): bool
    {
        if ((int)$process['company_id'] !== (int)$user['company_id']) {
            return false;
        }
        if (Permissions::can($user['role'], 'onboarding.manage')) {
            return true;
        }
        $emp = (int)($user['employee_id'] ?? 0);
        return match ($task['responsible']) {
            'it' => Permissions::can($user['role'], 'onboarding.it_tasks'),
            'lead' => $emp && (int)Db::value('SELECT manager_id FROM hr_employees WHERE id = ?', [$process['employee_id']]) === $emp,
            'employee' => $emp === (int)$process['employee_id'],
            'buddy' => $emp && $emp === (int)$process['buddy_id'],
            default => false,
        };
    }

    public static function canView(array $process, array $user): bool
    {
        if ((int)$process['company_id'] !== (int)$user['company_id']) {
            return false;
        }
        if (Permissions::can($user['role'], 'onboarding.manage') || Permissions::can($user['role'], 'onboarding.it_tasks')) {
            return true;
        }
        $emp = (int)($user['employee_id'] ?? 0);
        return $emp && ($emp === (int)$process['employee_id'] || $emp === (int)$process['buddy_id']
            || in_array((int)$process['employee_id'], Team::reports($emp), true));
    }

    public static function toggle(int $taskId, array $user): bool
    {
        $task = Db::one('SELECT * FROM hr_process_tasks WHERE id = ?', [$taskId]);
        $process = $task ? Db::one('SELECT * FROM hr_processes WHERE id = ?', [$task['process_id']]) : null;
        if (!$task || !$process || $process['status'] !== 'open' || !self::canComplete($task, $process, $user)) {
            throw new \DomainException('error.forbidden');
        }
        $done = $task['done_at'] === null;
        Db::update('hr_process_tasks', $done ? ['done_at' => now(), 'done_by' => (int)$user['id']] : ['done_at' => null, 'done_by' => null], ['id' => $taskId]);
        $openCount = (int)Db::value('SELECT COUNT(*) FROM hr_process_tasks WHERE process_id = ? AND done_at IS NULL', [$process['id']]);
        if ($openCount === 0) {
            Db::update('hr_processes', ['status' => 'done', 'completed_at' => now()], ['id' => $process['id']]);
            if ($process['kind'] === 'onboarding') {
                Db::run("UPDATE hr_employees SET status = 'active' WHERE id = ? AND status = 'onboarding'", [$process['employee_id']]);
            }
            Audit::log('process.completed', 'process', (int)$process['id'], [], $user);
        }
        return $done;
    }

    /** Offene Aufgaben, die der Benutzer erledigen kann (für Übersicht und „Meine To-dos“). */
    public static function myTasks(array $user): array
    {
        $rows = Db::all(
            "SELECT t.*, p.employee_id, p.buddy_id, p.kind, p.company_id, p.id AS pid, e.first_name, e.last_name
               FROM hr_process_tasks t JOIN hr_processes p ON p.id = t.process_id JOIN hr_employees e ON e.id = p.employee_id
              WHERE p.company_id = ? AND p.status = 'open' AND t.done_at IS NULL ORDER BY t.due_date", [(int)$user['company_id']]);
        $manage = Permissions::can($user['role'], 'onboarding.manage');
        return array_values(array_filter($rows, function ($r) use ($user, $manage) {
            $process = ['id' => $r['pid'], 'company_id' => $r['company_id'], 'employee_id' => $r['employee_id'], 'buddy_id' => $r['buddy_id']];
            // HR sieht in „Meine To-dos“ nur HR- und Facility-Aufgaben, sonst wird die Liste unübersichtlich
            if ($manage && !in_array($r['responsible'], ['hr', 'facility'], true)) {
                return false;
            }
            return self::canComplete($r, $process, $user);
        }));
    }

    public static function progress(int $processId): array
    {
        $r = Db::one('SELECT COUNT(*) AS total, SUM(CASE WHEN done_at IS NOT NULL THEN 1 ELSE 0 END) AS done,
                             SUM(CASE WHEN done_at IS NULL AND due_date < ? THEN 1 ELSE 0 END) AS overdue
                        FROM hr_process_tasks WHERE process_id = ?', [gmdate('Y-m-d'), $processId]);
        return ['total' => (int)$r['total'], 'done' => (int)$r['done'], 'overdue' => (int)$r['overdue']];
    }
}
