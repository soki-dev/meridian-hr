<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;
use Meridian\Core\Settings;

/** Löschkonzept: automatische Fristen, läuft per Cronjob (bin/cron.php). */
final class Retention
{
    /** @return array<string,int> Tabelle/Bereich => gelöschte Zeilen */
    public static function run(int $companyId): array
    {
        $cut = fn(string $key) => gmdate('Y-m-d H:i:s', time() - 86400 * max(1, (int)Settings::get($companyId, $key)));
        $result = [];

        $result['audit_log'] = Db::run('DELETE FROM hr_audit_log WHERE company_id = ? AND created_at < ?', [$companyId, $cut('retention.audit_days')])->rowCount();
        $result['access_log'] = Db::run('DELETE FROM hr_access_log WHERE company_id = ? AND created_at < ?', [$companyId, $cut('retention.access_days')])->rowCount();
        $result['login_attempts'] = Db::run('DELETE FROM hr_login_attempts WHERE created_at < ?', [$cut('retention.login_attempts_days')])->rowCount();
        $result['rejected_absences'] = Db::run(
            "DELETE FROM hr_absences WHERE status IN ('rejected','cancelled') AND created_at < ?
               AND employee_id IN (SELECT id FROM hr_employees WHERE company_id = ?)", [$cut('retention.rejected_absences_days'), $companyId])->rowCount();

        $timeCut = $cut('retention.time_entries_days');
        $old = Db::all('SELECT t.id FROM hr_time_entries t JOIN hr_employees e ON e.id = t.employee_id
                         WHERE e.company_id = ? AND t.ended_at IS NOT NULL AND t.ended_at < ?', [$companyId, $timeCut]);
        $ids = array_map(fn($r) => (int)$r['id'], $old);
        foreach (array_chunk($ids, 500) as $chunk) {
            Db::run('DELETE FROM hr_breaks WHERE time_entry_id IN (' . Db::in($chunk) . ')', $chunk);
            Db::run('DELETE FROM hr_time_entries WHERE id IN (' . Db::in($chunk) . ')', $chunk);
        }
        $result['time_entries'] = count($ids);

        $result['applications'] = Recruiting::purge($companyId);
        $result['rate_limits'] = Db::run('DELETE FROM hr_rate_limits WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)])->rowCount();
        // Dateien mit eigener Löschfrist (z. B. Abmahnungen)
        $files = Db::all('SELECT id FROM hr_files WHERE company_id = ? AND delete_after IS NOT NULL AND delete_after < ?', [$companyId, gmdate('Y-m-d')]);
        foreach ($files as $f) {
            Files::delete((int)$f['id']);
        }
        $result['files'] = count($files);

        // Anwesenheit ohne offene Buchung darf es nie geben (Sicherheitsnetz)
        $result['stale_presence'] = Db::run(
            'DELETE FROM hr_presence WHERE company_id = ? AND employee_id NOT IN (SELECT employee_id FROM hr_time_entries WHERE ended_at IS NULL)',
            [$companyId])->rowCount();
        return $result;
    }
}
