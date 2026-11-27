<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\Mailer;

/**
 * Hintergrundarbeit – aufgerufen per Strato-Cronjob über die geheime Cron-URL (/cron?token=…)
 * oder per Kommandozeile (bin/cron.php). Jede Erinnerung wird nur einmal verschickt (hr_reminders_sent).
 */
final class Cron
{
    public static function run(): array
    {
        $log = [];
        $lock = fopen(MERIDIAN_ROOT . '/storage/cron.lock', 'c');
        if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
            return ['skipped' => 'läuft bereits'];
        }
        try {
            foreach (Db::all('SELECT id, name FROM hr_companies') as $c) {
                $cid = (int)$c['id'];
                $r = Retention::run($cid);
                if (array_sum($r) > 0) {
                    Audit::log('retention.run', 'company', $cid, $r, ['id' => null, 'company_id' => $cid]);
                }
                $log[$c['name']] = ['deleted' => array_sum($r), 'reminders' => self::reminders($cid)];
            }
            Db::run('DELETE FROM hr_reminders_sent WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400 * 400)]);
            Db::run('DELETE FROM hr_mail_queue WHERE sent_at IS NOT NULL AND sent_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400 * 30)]);
            Db::run('DELETE FROM hr_user_tokens WHERE expires_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400 * 7)]);
            $log['mails_sent'] = Mailer::flush(200);
            $log['push_sent'] = Push::flush(200);
            Db::run('DELETE FROM hr_api_challenges WHERE expires_at < ?', [now()]);
            Db::run('DELETE FROM hr_api_tokens WHERE expires_at < ? OR revoked_at < ?', [now(), gmdate('Y-m-d H:i:s', time() - 86400 * 30)]);
            Db::run('DELETE FROM hr_api_events WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400 * 30)]);
            Db::run('DELETE FROM hr_notifications WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400 * 180)]);
            file_put_contents(MERIDIAN_ROOT . '/storage/cron.last', gmdate('c'));
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
        return $log;
    }

    private static function once(string $key): bool
    {
        if (Db::value('SELECT rkey FROM hr_reminders_sent WHERE rkey = ?', [$key])) {
            return false;
        }
        Db::insert('hr_reminders_sent', ['rkey' => mb_substr($key, 0, 120), 'created_at' => now()]);
        return true;
    }

    private static function reminders(int $cid): int
    {
        $n = 0;
        $today = gmdate('Y-m-d');
        $users = Db::all('SELECT u.id, u.company_id, u.employee_id, u.role, u.email, u.locale FROM hr_users u WHERE u.company_id = ? AND u.active = 1', [$cid]);

        // 1) Fällige On-/Offboarding-Schritte (täglich eine Sammelmail je Person)
        foreach ($users as $u) {
            $due = array_filter(Onboarding::myTasks($u), fn($t) => $t['due_date'] <= gmdate('Y-m-d', strtotime('+3 days')));
            if ($due && self::once("onb:{$u['id']}:$today")) {
                Notify::user((int)$u['id'], 'onboarding_due', ['n' => count($due), 'list' => implode("\n", array_map(fn($t) => '• ' . $t['title'] . ' (' . $t['first_name'] . ' ' . $t['last_name'] . ', ' . fmt_date($t['due_date']) . ')', array_slice($due, 0, 10)))], '/onboarding');
                $n++;
            }
        }
        // 2) Zertifikate/Arbeitserlaubnisse laufen in 30 Tagen ab → HR
        foreach (Db::all("SELECT q.*, e.first_name, e.last_name FROM hr_qualifications q JOIN hr_employees e ON e.id = q.employee_id
                           WHERE e.company_id = ? AND e.status <> 'left' AND q.valid_until BETWEEN ? AND ?", [$cid, $today, gmdate('Y-m-d', strtotime('+30 days'))]) as $q) {
            if (self::once("qual:{$q['id']}:{$q['valid_until']}")) {
                Notify::withCap($cid, 'qualifications.manage', 'qualification_expiring', ['who' => $q['first_name'] . ' ' . $q['last_name'], 'what' => $q['name'], 'date' => fmt_date($q['valid_until'])], '/employees/' . $q['employee_id'] . '#qualifications');
                $n++;
            }
        }
        // 3) Offene Urlaubsanträge älter als 3 Tage → Freigebende erinnern
        foreach (Db::all("SELECT a.*, e.first_name, e.last_name FROM hr_absences a JOIN hr_employees e ON e.id = a.employee_id
                           WHERE e.company_id = ? AND a.status IN ('pending','pending_hr') AND a.created_at < ?", [$cid, gmdate('Y-m-d H:i:s', time() - 3 * 86400)]) as $a) {
            if (self::once("abs:{$a['id']}:{$a['status']}")) {
                Notify::approvers((int)$a['employee_id'], 'absences', 'absence_reminder', ['who' => $a['first_name'] . ' ' . $a['last_name'], 'period' => fmt_date($a['start_date']) . ' – ' . fmt_date($a['end_date'])]);
                $n++;
            }
        }
        // 4) Vergessen auszustempeln (seit mehr als 12 Stunden eingestempelt)
        foreach (Db::all('SELECT t.id, t.employee_id FROM hr_time_entries t JOIN hr_employees e ON e.id = t.employee_id
                           WHERE e.company_id = ? AND t.ended_at IS NULL AND t.started_at < ?', [$cid, gmdate('Y-m-d H:i:s', time() - 12 * 3600)]) as $t) {
            if (self::once("clock:{$t['id']}")) {
                Notify::employee((int)$t['employee_id'], 'clock_forgotten', [], '/time');
                $n++;
            }
        }
        // 5) Richtlinie nach 7 Tagen noch nicht bestätigt
        foreach (Db::all("SELECT p.id, p.title, p.version, e.id AS eid FROM hr_policies p JOIN hr_employees e ON e.company_id = p.company_id AND e.status <> 'left'
                           WHERE p.company_id = ? AND p.requires_ack = 1 AND p.published_at < ?
                             AND NOT EXISTS (SELECT 1 FROM hr_policy_acks a WHERE a.policy_id = p.id AND a.version = p.version AND a.employee_id = e.id)",
            [$cid, gmdate('Y-m-d H:i:s', time() - 7 * 86400)]) as $p) {
            if (self::once("pol:{$p['id']}:{$p['version']}:{$p['eid']}")) {
                Notify::employee((int)$p['eid'], 'policy_reminder', ['title' => $p['title']], '/policies/' . $p['id']);
                $n++;
            }
        }
        // 6) Mitarbeitergespräch morgen → beide Seiten
        foreach (Db::all("SELECT * FROM hr_reviews WHERE company_id = ? AND status IN ('preparation','meeting') AND scheduled_at BETWEEN ? AND ?",
            [$cid, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', time() + 36 * 3600)]) as $r) {
            if (self::once("review:{$r['id']}:soon")) {
                foreach ([(int)$r['employee_id'], (int)$r['manager_id']] as $eid) {
                    Notify::employee($eid, 'review_soon', ['title' => $r['title'], 'date' => local_time($r['scheduled_at'], 'Europe/Berlin', 'd.m.Y H:i')], '/reviews/' . $r['id']);
                }
                $n++;
            }
        }
        return $n;
    }
}
