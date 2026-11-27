<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\Settings;
use Meridian\Core\View;
use Meridian\Domain\TimeClock;
use Meridian\Domain\Team;

final class TimeController
{
    use Concerns;

    public function index(): void
    {
        $emp = $this->requireEmployee();
        $tz = user_tz();
        $zone = new \DateTimeZone($tz);
        $open = TimeClock::openEntry((int)$emp['id']);
        $days = [];
        $weekMinutes = 0;
        $monday = (new \DateTimeImmutable('monday this week', $zone));
        for ($i = 0; $i < 14; $i++) {
            $date = (new \DateTimeImmutable('today', $zone))->modify("-$i days")->format('Y-m-d');
            $sum = TimeClock::daySummary((int)$emp['id'], $date, $tz);
            if ($sum['entries'] || $i === 0) {
                $days[$date] = $sum;
            }
            if ($date >= $monday->format('Y-m-d')) {
                $weekMinutes += $sum['work'];
            }
        }
        $weekly = (float)(Db::value('SELECT weekly_hours FROM hr_contracts WHERE employee_id = ? ORDER BY start_date DESC LIMIT 1', [$emp['id']]) ?? 40);
        View::render('time', [
            'title' => t('nav.time'),
            'emp' => $emp,
            'tz' => $tz,
            'open' => $open,
            'onBreak' => $open && TimeClock::openBreak((int)$open['id']),
            'days' => $days,
            'weekMinutes' => $weekMinutes,
            'weeklyTarget' => (int)round($weekly * 60),
            'locations' => Db::all('SELECT id, name FROM hr_locations WHERE company_id = ? AND active = 1 ORDER BY name', [$emp['company_id']]),
            'tasks' => Db::all("SELECT id, title, project FROM hr_tasks WHERE assignee_id = ? AND status <> 'done' ORDER BY title", [$emp['id']]),
            'cityMode' => Settings::get((int)$emp['company_id'], 'globe.max_precision') === 'city' && (int)$emp['city_consent'] === 1,
            'corrections' => Db::all('SELECT * FROM hr_time_corrections WHERE employee_id = ? ORDER BY created_at DESC LIMIT 5', [$emp['id']]),
        ]);
    }

    public function clockIn(): void
    {
        $emp = $this->requireEmployee();
        $lat = input('approx_lat');
        $lng = input('approx_lng');
        try {
            TimeClock::clockIn($emp, [
                'place' => input('place', 'office'),
                'location_id' => (int)input('location_id') ?: null,
                'place_label' => input('place_label'),
                'task_id' => (int)input('task_id') ?: null,
                'approx_lat' => is_numeric($lat) ? round((float)$lat, 1) : null,
                'approx_lng' => is_numeric($lng) ? round((float)$lng, 1) : null,
            ]);
            flash(t('time.clocked_in'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        $this->back('/time');
    }

    public function clockOut(): void
    {
        $emp = $this->requireEmployee();
        try {
            TimeClock::clockOut($emp);
            flash(t('time.clocked_out'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        $this->back('/time');
    }

    public function toggleBreak(): void
    {
        $emp = $this->requireEmployee();
        try {
            flash(TimeClock::toggleBreak($emp) ? t('time.break_started') : t('time.break_ended'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        $this->back('/time');
    }

    public function setTask(): void
    {
        $emp = $this->requireEmployee();
        TimeClock::setTask($emp, (int)input('task_id') ?: null);
        flash(t('time.task_set'));
        $this->back('/time');
    }

    public function requestCorrection(): void
    {
        $emp = $this->requireEmployee();
        $tz = new \DateTimeZone(user_tz());
        $date = input_date('date');
        $from = input('start');
        $to = input('end');
        $reason = input('reason');
        if (!$date || !preg_match('/^\d{2}:\d{2}$/', $from) || !preg_match('/^\d{2}:\d{2}$/', $to) || mb_strlen($reason) < 5) {
            flash(t('time.correction_invalid'), 'error');
            $this->back('/time');
        }
        $start = (new \DateTimeImmutable("$date $from", $tz))->setTimezone(new \DateTimeZone('UTC'));
        $end = (new \DateTimeImmutable("$date $to", $tz))->setTimezone(new \DateTimeZone('UTC'));
        if ($end <= $start) {
            $end = $end->modify('+1 day');
        }
        $entryId = (int)input('entry_id') ?: null;
        if ($entryId && !Db::value('SELECT id FROM hr_time_entries WHERE id = ? AND employee_id = ? AND ended_at IS NOT NULL', [$entryId, $emp['id']])) {
            $entryId = null;
        }
        $id = Db::insert('hr_time_corrections', [
            'employee_id' => (int)$emp['id'],
            'time_entry_id' => $entryId,
            'requested_start' => $start->format('Y-m-d H:i:s'),
            'requested_end' => $end->format('Y-m-d H:i:s'),
            'reason' => mb_substr($reason, 0, 500),
            'status' => 'pending',
            'created_at' => now(),
        ]);
        Audit::log('time.correction_requested', 'time_correction', $id);
        \Meridian\Domain\Notify::approvers((int)$emp['id'], 'time', 'correction_requested', ['who' => $emp['first_name'] . ' ' . $emp['last_name'], 'date' => fmt_date($date)]);
        flash(t('time.correction_sent'));
        $this->back('/time');
    }

    /** CSV-Export für die Lohnabrechnung (Monat). */
    public function export(): void
    {
        require_cap('time.export');
        $u = $this->user();
        $month = preg_match('/^\d{4}-\d{2}$/', input('month')) ? input('month') : gmdate('Y-m');
        $from = "$month-01 00:00:00";
        $to = (new \DateTimeImmutable("$month-01"))->modify('+1 month')->format('Y-m-d 00:00:00');
        $rows = Db::all(
            'SELECT e.personnel_no, e.first_name, e.last_name, t.id, t.started_at, t.ended_at, t.work_place, l.timezone
               FROM hr_time_entries t JOIN hr_employees e ON e.id = t.employee_id LEFT JOIN hr_locations l ON l.id = e.location_id
              WHERE e.company_id = ? AND t.started_at >= ? AND t.started_at < ? AND t.ended_at IS NOT NULL
              ORDER BY e.last_name, t.started_at', [$u['company_id'], $from, $to]);
        Audit::log('time.exported', 'company', (int)$u['company_id'], ['month' => $month, 'rows' => count($rows)]);
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"zeiten-$month.csv\"");
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Personalnummer', 'Nachname', 'Vorname', 'Datum', 'Beginn', 'Ende', 'Pause (min)', 'Arbeitszeit (min)', 'Arbeitsort'], ';');
        foreach ($rows as $r) {
            $tz = $r['timezone'] ?: 'Europe/Berlin';
            $breaks = 0;
            foreach (Db::all('SELECT started_at, ended_at FROM hr_breaks WHERE time_entry_id = ? AND ended_at IS NOT NULL', [$r['id']]) as $b) {
                $breaks += intdiv(strtotime($b['ended_at'] . ' UTC') - strtotime($b['started_at'] . ' UTC'), 60);
            }
            $work = intdiv(strtotime($r['ended_at'] . ' UTC') - strtotime($r['started_at'] . ' UTC'), 60) - $breaks;
            fputcsv($out, [$r['personnel_no'], $r['last_name'], $r['first_name'], local_time($r['started_at'], $tz, 'Y-m-d'),
                local_time($r['started_at'], $tz), local_time($r['ended_at'], $tz), $breaks, $work, $r['work_place']], ';');
        }
        fclose($out);
    }
}
