<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\Settings;

/**
 * Stempeluhr. Koppelt Zeiterfassung und Globus: Nur wer eingestempelt ist, hat eine
 * Zeile in hr_presence. Beim Ausstempeln wird sie sofort gelöscht.
 */
final class TimeClock
{
    public const PLACES = ['office', 'home', 'client', 'travel'];

    public static function openEntry(int $employeeId): ?array
    {
        return Db::one('SELECT * FROM hr_time_entries WHERE employee_id = ? AND ended_at IS NULL ORDER BY started_at DESC LIMIT 1', [$employeeId]);
    }

    public static function openBreak(int $entryId): ?array
    {
        return Db::one('SELECT * FROM hr_breaks WHERE time_entry_id = ? AND ended_at IS NULL', [$entryId]);
    }

    /**
     * @param array{place:string,location_id?:?int,place_label?:?string,task_id?:?int,approx_lat?:?float,approx_lng?:?float,at?:?string,source?:string} $opts
     *        at = Zeitpunkt (UTC) einer offline in der App erfassten Stempelung, sonst jetzt
     */
    public static function clockIn(array $employee, array $opts): int
    {
        if (self::openEntry((int)$employee['id'])) {
            throw new \DomainException('time.already_in');
        }
        $place = in_array($opts['place'] ?? '', self::PLACES, true) ? $opts['place'] : 'office';
        $locationId = $opts['location_id'] ?? null;
        if ($place === 'travel' && !$locationId && ($trip = Trips::activeFor((int)$employee['id']))) {
            // Genehmigte Dienstreise: Reiseziel ist eine dienstliche Angabe, keine Ortung
            if ($trip['destination_location_id']) {
                $locationId = (int)$trip['destination_location_id'];
            } else {
                $opts['trip_city'] = [$trip['destination_city'], (float)$trip['lat'], (float)$trip['lng']];
            }
            $opts['place_label'] = $opts['place_label'] ?? null ?: $trip['purpose'];
        }
        if ($place === 'office' || ($place === 'home' && !$locationId)) {
            // Büro: zugewiesener Standort. Homeoffice: Heimatstandort (keine Privatadresse!)
            $locationId = $locationId ?: ($employee['location_id'] ? (int)$employee['location_id'] : null);
        }
        if ($locationId && !Db::value('SELECT id FROM hr_locations WHERE id = ? AND company_id = ?', [$locationId, $employee['company_id']])) {
            $locationId = $employee['location_id'] ? (int)$employee['location_id'] : null;
        }
        $taskId = $opts['task_id'] ?? null;
        if ($taskId && !Db::value('SELECT id FROM hr_tasks WHERE id = ? AND assignee_id = ?', [$taskId, $employee['id']])) {
            $taskId = null;
        }

        $at = self::checkedTime((int)$employee['id'], $opts['at'] ?? null, null);
        return Db::tx(function () use ($employee, $place, $locationId, $opts, $taskId, $at) {
            $id = Db::insert('hr_time_entries', [
                'employee_id' => (int)$employee['id'],
                'started_at' => $at,
                'work_place' => $place,
                'location_id' => $locationId,
                'place_label' => mb_substr((string)($opts['place_label'] ?? ''), 0, 190) ?: null,
                'task_id' => $taskId,
                'source' => in_array($opts['source'] ?? 'web', ['web', 'app', 'app_offline'], true) ? ($opts['source'] ?? 'web') : 'web',
                'created_at' => now(),
            ]);
            if ($taskId) {
                Db::update('hr_tasks', ['status' => 'in_progress', 'updated_at' => now()], ['id' => $taskId]);
            }
            self::writePresence($employee, $place, $locationId, $taskId, $opts);
            return $id;
        });
    }

    public static function clockOut(array $employee, ?string $at = null): void
    {
        $entry = self::openEntry((int)$employee['id']);
        if (!$entry) {
            throw new \DomainException('time.not_in');
        }
        $at = self::checkedTime((int)$employee['id'], $at, $entry);
        Db::tx(function () use ($entry, $employee, $at) {
            Db::run('UPDATE hr_breaks SET ended_at = ? WHERE time_entry_id = ? AND ended_at IS NULL', [$at, $entry['id']]);
            Db::update('hr_time_entries', ['ended_at' => $at], ['id' => $entry['id']]);
            Db::run('DELETE FROM hr_presence WHERE employee_id = ?', [$employee['id']]);
        });
    }

    /** Offline-Zeitpunkt prüfen: höchstens 48 h zurück, nicht in der Zukunft, nicht vor der letzten Stempelung. */
    public const OFFLINE_MAX_HOURS = 48;

    private static function checkedTime(int $employeeId, ?string $at, ?array $openEntry): string
    {
        if ($at === null || $at === '') {
            return now();
        }
        $ts = strtotime($at . ' UTC');
        if ($ts === false || $ts > time() + 120 || $ts < time() - self::OFFLINE_MAX_HOURS * 3600) {
            throw new \DomainException('time.offline_too_old');
        }
        $ts = min($ts, time());
        $last = $openEntry ? strtotime($openEntry['started_at'] . ' UTC')
            : (($v = Db::value('SELECT MAX(ended_at) FROM hr_time_entries WHERE employee_id = ?', [$employeeId])) ? strtotime($v . ' UTC') : 0);
        if ($ts < $last) {
            throw new \DomainException('time.offline_conflict');
        }
        return gmdate('Y-m-d H:i:s', $ts);
    }

    public static function toggleBreak(array $employee): bool
    {
        $entry = self::openEntry((int)$employee['id']);
        if (!$entry) {
            throw new \DomainException('time.not_in');
        }
        $open = self::openBreak((int)$entry['id']);
        if ($open) {
            Db::update('hr_breaks', ['ended_at' => now()], ['id' => $open['id']]);
            Db::update('hr_presence', ['status' => $entry['work_place'], 'updated_at' => now()], ['employee_id' => $employee['id']]);
            return false;
        }
        Db::insert('hr_breaks', ['time_entry_id' => $entry['id'], 'started_at' => now()]);
        Db::update('hr_presence', ['status' => 'break', 'updated_at' => now()], ['employee_id' => $employee['id']]);
        return true;
    }

    /** Aktuelle Aufgabe wechseln (wird auf dem Globus angezeigt). */
    public static function setTask(array $employee, ?int $taskId): void
    {
        $label = $taskId ? Db::value('SELECT title FROM hr_tasks WHERE id = ? AND assignee_id = ?', [$taskId, $employee['id']]) : null;
        $entry = self::openEntry((int)$employee['id']);
        if ($entry) {
            Db::update('hr_time_entries', ['task_id' => $label ? $taskId : null], ['id' => $entry['id']]);
            Db::update('hr_presence', ['task_label' => $label, 'updated_at' => now()], ['employee_id' => $employee['id']]);
        }
    }

    private static function writePresence(array $employee, string $place, ?int $locationId, ?int $taskId, array $opts): void
    {
        $city = null;
        $lat = null;
        $lng = null;
        $precision = Settings::get((int)$employee['company_id'], 'globe.max_precision');
        if ($precision === 'city' && (int)$employee['city_consent'] === 1
            && isset($opts['approx_lat'], $opts['approx_lng']) && in_array($place, ['client', 'travel'], true)) {
            // Auf Stadt runden, Rohkoordinaten verwerfen
            $c = Cities::nearest((float)$opts['approx_lat'], (float)$opts['approx_lng']);
            if ($c) {
                [$city, $lat, $lng] = [$c['city'], $c['lat'], $c['lng']];
            }
        }
        if ($city === null && isset($opts['trip_city'])) {
            [$city, $lat, $lng] = $opts['trip_city'];
        }
        Db::run('DELETE FROM hr_presence WHERE employee_id = ?', [$employee['id']]);
        Db::insert('hr_presence', [
            'employee_id' => (int)$employee['id'],
            'company_id' => (int)$employee['company_id'],
            'status' => $place,
            'location_id' => $locationId,
            'home_location_id' => $employee['location_id'] ?: null,
            'city' => $city,
            'lat' => $lat,
            'lng' => $lng,
            'task_label' => $taskId ? Db::value('SELECT title FROM hr_tasks WHERE id = ?', [$taskId]) : null,
            'updated_at' => now(),
        ]);
    }

    /** Tageszusammenfassung inkl. ArbZG-Warnungen in der Zeitzone der Person. */
    public static function daySummary(int $employeeId, string $date, string $tz): array
    {
        $zone = new \DateTimeZone($tz);
        $dayStart = (new \DateTimeImmutable($date . ' 00:00:00', $zone))->setTimezone(new \DateTimeZone('UTC'));
        $dayEnd = $dayStart->modify('+1 day');
        $entries = Db::all('SELECT * FROM hr_time_entries WHERE employee_id = ? AND started_at >= ? AND started_at < ? ORDER BY started_at',
            [$employeeId, $dayStart->format('Y-m-d H:i:s'), $dayEnd->format('Y-m-d H:i:s')]);
        $segments = [];
        foreach ($entries as &$en) {
            $start = strtotime($en['started_at'] . ' UTC');
            $end = $en['ended_at'] ? strtotime($en['ended_at'] . ' UTC') : time();
            $breakMin = 0;
            foreach (Db::all('SELECT started_at, ended_at FROM hr_breaks WHERE time_entry_id = ?', [$en['id']]) as $b) {
                $bEnd = $b['ended_at'] ? strtotime($b['ended_at'] . ' UTC') : time();
                $breakMin += max(0, intdiv($bEnd - strtotime($b['started_at'] . ' UTC'), 60));
            }
            $en['break_minutes'] = $breakMin;
            $en['work_minutes'] = max(0, intdiv($end - $start, 60) - $breakMin);
            $segments[] = ['start' => $start, 'end' => $end, 'breaks' => $breakMin];
        }
        unset($en);
        $prev = Db::value('SELECT ended_at FROM hr_time_entries WHERE employee_id = ? AND ended_at IS NOT NULL AND started_at < ? ORDER BY ended_at DESC LIMIT 1',
            [$employeeId, $dayStart->format('Y-m-d H:i:s')]);
        $eval = WorkTimeRules::evaluateDay($segments, $prev ? strtotime($prev . ' UTC') : null);
        return ['entries' => $entries] + $eval;
    }

    /** Korrekturantrag entscheiden (Web und App). @return string approved|rejected */
    public static function decideCorrection(int $id, bool $approve, array $user): string
    {
        $c = Db::one("SELECT c.*, l.timezone FROM hr_time_corrections c JOIN hr_employees e ON e.id = c.employee_id
                        LEFT JOIN hr_locations l ON l.id = e.location_id WHERE c.id = ? AND c.status = 'pending'", [$id]);
        if (!$c || !Team::canApprove($user, (int)$c['employee_id'], 'time')) {
            throw new \DomainException('error.forbidden');
        }
        $date = local_time($c['requested_start'], $c['timezone'] ?: 'Europe/Berlin', 'd.m.Y');
        if ($approve) {
            self::applyCorrection($c, $user);
        } else {
            Db::update('hr_time_corrections', ['status' => 'rejected', 'decided_by' => $user['id'], 'decided_at' => now()], ['id' => $id]);
            Audit::log('time.correction_rejected', 'time_correction', $id, [], $user);
        }
        Notify::employee((int)$c['employee_id'], $approve ? 'correction_approved' : 'correction_rejected', ['date' => $date], '/time');
        return $approve ? 'approved' : 'rejected';
    }

    /** Korrektur freigeben und anwenden. Originalwerte bleiben im Audit-Log erhalten. */
    public static function applyCorrection(array $correction, array $approver): void
    {
        Db::tx(function () use ($correction, $approver) {
            if ($correction['time_entry_id']) {
                $old = Db::one('SELECT started_at, ended_at FROM hr_time_entries WHERE id = ?', [$correction['time_entry_id']]);
                Db::update('hr_time_entries', ['started_at' => $correction['requested_start'], 'ended_at' => $correction['requested_end']],
                    ['id' => $correction['time_entry_id']]);
                Audit::log('time.corrected', 'time_entry', (int)$correction['time_entry_id'],
                    ['old' => $old, 'new' => [$correction['requested_start'], $correction['requested_end']], 'reason' => $correction['reason']], $approver);
            } else {
                $id = Db::insert('hr_time_entries', [
                    'employee_id' => $correction['employee_id'],
                    'started_at' => $correction['requested_start'],
                    'ended_at' => $correction['requested_end'],
                    'work_place' => 'office',
                    'source' => 'correction',
                    'note' => mb_substr($correction['reason'], 0, 255),
                    'created_at' => now(),
                ]);
                Audit::log('time.added', 'time_entry', $id, ['reason' => $correction['reason']], $approver);
            }
            Db::update('hr_time_corrections', ['status' => 'approved', 'decided_by' => $approver['id'], 'decided_at' => now()], ['id' => $correction['id']]);
        });
    }
}
