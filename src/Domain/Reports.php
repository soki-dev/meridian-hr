<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;
use Meridian\Core\Settings;

/**
 * Auswertungen – ausschließlich aggregiert. Gruppen unter der Mindestgröße werden ausgeblendet,
 * damit keine Rückschlüsse auf Einzelne möglich sind (z. B. Krankheitsquote, Überstunden).
 */
final class Reports
{
    public static function minGroup(int $companyId): int
    {
        return max(2, (int)Settings::get($companyId, 'reports.min_group'));
    }

    /** @return array{rows:array,total:int} */
    public static function headcount(int $companyId, string $by): array
    {
        $col = $by === 'location' ? 'l.name' : 'd.name';
        $rows = Db::all("SELECT COALESCE($col, '–') AS label, COUNT(*) AS n,
                                SUM(CASE WHEN e.status = 'onboarding' THEN 1 ELSE 0 END) AS onboarding,
                                SUM(CASE WHEN c.work_model = 'parttime' THEN 1 ELSE 0 END) AS parttime
                           FROM hr_employees e LEFT JOIN hr_departments d ON d.id = e.department_id LEFT JOIN hr_locations l ON l.id = e.location_id
                           LEFT JOIN hr_contracts c ON c.id = (SELECT MAX(c2.id) FROM hr_contracts c2 WHERE c2.employee_id = e.id)
                          WHERE e.company_id = ? AND e.status <> 'left' GROUP BY $col ORDER BY n DESC", [$companyId]);
        return ['rows' => $rows, 'total' => array_sum(array_column($rows, 'n'))];
    }

    /** Ein- und Austritte der letzten 12 Monate, Fluktuationsquote. */
    public static function movement(int $companyId): array
    {
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = gmdate('Y-m', strtotime("first day of -$i months"));
            $months[$m] = ['month' => $m, 'entries' => 0, 'exits' => 0];
        }
        $from = array_key_first($months) . '-01';
        foreach (Db::all('SELECT entry_date, exit_date FROM hr_employees WHERE company_id = ?', [$companyId]) as $r) {
            foreach (['entry_date' => 'entries', 'exit_date' => 'exits'] as $col => $key) {
                if ($r[$col] && $r[$col] >= $from && $r[$col] <= gmdate('Y-m-d') && isset($months[substr($r[$col], 0, 7)])) {
                    $months[substr($r[$col], 0, 7)][$key]++;
                }
            }
        }
        $exits = array_sum(array_column($months, 'exits'));
        $headcount = (int)Db::value("SELECT COUNT(*) FROM hr_employees WHERE company_id = ? AND status <> 'left'", [$companyId]);
        return ['months' => array_values($months), 'entries' => array_sum(array_column($months, 'entries')), 'exits' => $exits,
            'turnover' => $headcount ? round($exits / max(1, $headcount + $exits / 2) * 100, 1) : 0.0];
    }

    /** Krankheitsquote der letzten 90 Tage je Abteilung (nur ab Mindestgruppengröße). */
    public static function sickness(int $companyId): array
    {
        $from = gmdate('Y-m-d', strtotime('-90 days'));
        $to = gmdate('Y-m-d');
        $workdays = VacationCalculator::workingDays($from, $to);
        $min = self::minGroup($companyId);
        $out = [];
        foreach (self::departments($companyId) as $d) {
            if ($d['n'] < $min) {
                $out[] = ['label' => $d['name'], 'n' => (int)$d['n'], 'rate' => null];
                continue;
            }
            $rows = Db::all("SELECT a.start_date, a.end_date FROM hr_absences a JOIN hr_absence_types t ON t.id = a.type_id JOIN hr_employees e ON e.id = a.employee_id
                              WHERE e.department_id = ? AND t.code = 'sick' AND a.status IN ('reported','approved') AND a.end_date >= ? AND a.start_date <= ?",
                [$d['id'], $from, $to]);
            $days = 0.0;
            foreach ($rows as $r) {
                $days += VacationCalculator::workingDays(max($r['start_date'], $from), min($r['end_date'], $to));
            }
            $out[] = ['label' => $d['name'], 'n' => (int)$d['n'], 'rate' => round($days / max(1, $d['n'] * $workdays) * 100, 1)];
        }
        return $out;
    }

    /** Durchschnittlicher Stundensaldo der letzten 4 Wochen je Abteilung. */
    public static function overtime(int $companyId): array
    {
        $from = gmdate('Y-m-d 00:00:00', strtotime('-28 days'));
        $min = self::minGroup($companyId);
        $minutes = [];
        foreach (Db::all('SELECT t.id, t.employee_id, t.started_at, t.ended_at FROM hr_time_entries t JOIN hr_employees e ON e.id = t.employee_id
                           WHERE e.company_id = ? AND t.started_at >= ? AND t.ended_at IS NOT NULL', [$companyId, $from]) as $t) {
            $breaks = 0;
            foreach (Db::all('SELECT started_at, ended_at FROM hr_breaks WHERE time_entry_id = ? AND ended_at IS NOT NULL', [$t['id']]) as $b) {
                $breaks += (strtotime($b['ended_at']) - strtotime($b['started_at'])) / 60;
            }
            $minutes[$t['employee_id']] = ($minutes[$t['employee_id']] ?? 0) + (strtotime($t['ended_at']) - strtotime($t['started_at'])) / 60 - $breaks;
        }
        $out = [];
        foreach (self::departments($companyId) as $d) {
            $emps = Db::all("SELECT e.id, c.weekly_hours FROM hr_employees e LEFT JOIN hr_contracts c ON c.id = (SELECT MAX(c2.id) FROM hr_contracts c2 WHERE c2.employee_id = e.id)
                              WHERE e.department_id = ? AND e.status = 'active'", [$d['id']]);
            // Nur Personen mit erfassten Zeiten im Zeitraum zählen
            $tracked = array_filter($emps, fn($e) => isset($minutes[$e['id']]));
            if (count($tracked) < $min) {
                $out[] = ['label' => $d['name'], 'n' => count($tracked), 'avg_balance' => null, 'over_48h' => null];
                continue;
            }
            $balances = [];
            $over = 0;
            foreach ($tracked as $e) {
                $worked = $minutes[$e['id']];
                $balances[] = $worked - (float)($e['weekly_hours'] ?? 40) * 60 * 4;
                if ($worked / 4 > 48 * 60) {
                    $over++;
                }
            }
            $out[] = ['label' => $d['name'], 'n' => count($tracked), 'avg_balance' => (int)round(array_sum($balances) / count($balances)), 'over_48h' => $over];
        }
        return $out;
    }

    /** Resturlaub je Abteilung (Verfallsrisiko zum Jahresende). */
    public static function vacation(int $companyId): array
    {
        $year = (int)gmdate('Y');
        $min = self::minGroup($companyId);
        $out = [];
        foreach (self::departments($companyId) as $d) {
            if ($d['n'] < $min) {
                $out[] = ['label' => $d['name'], 'n' => (int)$d['n'], 'avg_remaining' => null, 'many_left' => null];
                continue;
            }
            $rem = [];
            foreach (Db::all("SELECT id FROM hr_employees WHERE department_id = ? AND status <> 'left'", [$d['id']]) as $e) {
                $rem[] = VacationCalculator::balance((int)$e['id'], $year)['remaining'];
            }
            $out[] = ['label' => $d['name'], 'n' => (int)$d['n'], 'avg_remaining' => round(array_sum($rem) / count($rem), 1),
                'many_left' => count(array_filter($rem, fn($r) => $r >= 10))];
        }
        return $out;
    }

    public static function recruiting(int $companyId): array
    {
        $since = gmdate('Y-m-d H:i:s', strtotime('-365 days'));
        $byStage = [];
        foreach (Db::all('SELECT stage, COUNT(*) AS n FROM hr_applications WHERE company_id = ? AND created_at >= ? GROUP BY stage', [$companyId, $since]) as $r) {
            $byStage[$r['stage']] = (int)$r['n'];
        }
        $bySource = Db::all('SELECT COALESCE(source, \'other\') AS label, COUNT(*) AS n,
                                    SUM(CASE WHEN stage = \'hired\' THEN 1 ELSE 0 END) AS hired
                               FROM hr_applications WHERE company_id = ? AND created_at >= ? GROUP BY source ORDER BY n DESC', [$companyId, $since]);
        $hired = Db::all("SELECT created_at, decided_at FROM hr_applications WHERE company_id = ? AND stage = 'hired' AND decided_at IS NOT NULL AND created_at >= ?", [$companyId, $since]);
        $tth = $hired ? round(array_sum(array_map(fn($r) => (strtotime($r['decided_at']) - strtotime($r['created_at'])) / 86400, $hired)) / count($hired)) : null;
        return [
            'open_jobs' => (int)Db::value("SELECT COUNT(*) FROM hr_jobs WHERE company_id = ? AND status = 'open'", [$companyId]),
            'open_positions' => (int)Db::value("SELECT COALESCE(SUM(headcount),0) FROM hr_jobs WHERE company_id = ? AND status = 'open'", [$companyId]),
            'pending_jobs' => (int)Db::value("SELECT COUNT(*) FROM hr_jobs WHERE company_id = ? AND status = 'pending'", [$companyId]),
            'applications' => array_sum($byStage),
            'by_stage' => $byStage,
            'by_source' => $bySource,
            'time_to_hire' => $tth,
            'per_job' => Db::all("SELECT j.title, j.status, COUNT(a.id) AS n, SUM(CASE WHEN a.stage IN ('interview','offer') THEN 1 ELSE 0 END) AS late
                                   FROM hr_jobs j LEFT JOIN hr_applications a ON a.job_id = j.id
                                  WHERE j.company_id = ? AND j.status IN ('open','paused') GROUP BY j.id, j.title, j.status ORDER BY n DESC", [$companyId]),
        ];
    }

    private static function departments(int $companyId): array
    {
        return Db::all("SELECT d.id, d.name, (SELECT COUNT(*) FROM hr_employees e WHERE e.department_id = d.id AND e.status <> 'left') AS n
                          FROM hr_departments d WHERE d.company_id = ? ORDER BY d.name", [$companyId]);
    }
}
