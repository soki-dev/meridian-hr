<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\Settings;

final class Absences
{
    public const OPEN = ['pending', 'pending_hr'];

    public static function types(int $companyId): array
    {
        return Db::all('SELECT * FROM hr_absence_types WHERE company_id = ? ORDER BY id', [$companyId]);
    }

    public static function request(array $employee, int $typeId, string $start, string $end, bool $halfDay, string $note, ?int $substituteId, array $user): int
    {
        $type = Db::one('SELECT * FROM hr_absence_types WHERE id = ? AND company_id = ?', [$typeId, $employee['company_id']]);
        if (!$type) {
            throw new \DomainException('absence.invalid_type');
        }
        if ($end < $start) {
            throw new \DomainException('absence.invalid_range');
        }
        $overlap = Db::value("SELECT COUNT(*) FROM hr_absences WHERE employee_id = ? AND status NOT IN ('rejected','cancelled')
                                AND start_date <= ? AND end_date >= ?", [$employee['id'], $end, $start]);
        if ($overlap) {
            throw new \DomainException('absence.overlap');
        }
        $loc = $employee['location_id'] ? Db::one('SELECT country, region FROM hr_locations WHERE id = ?', [$employee['location_id']]) : null;
        $days = VacationCalculator::workingDays($start, $end, $loc['country'] ?? 'DE', $loc['region'] ?? null, $halfDay && $start === $end);
        if ((int)$type['counts_vacation'] === 1) {
            $balance = VacationCalculator::balance((int)$employee['id'], (int)substr($start, 0, 4));
            if ($days > $balance['remaining']) {
                throw new \DomainException('absence.not_enough');
            }
        }
        $status = (int)$type['needs_approval'] === 1 ? 'pending' : 'reported';
        if ($status === 'pending' && !$employee['manager_id']) {
            $status = 'pending_hr'; // ohne Teamleitung direkt an HR
        }
        $id = Db::insert('hr_absences', [
            'employee_id' => (int)$employee['id'],
            'type_id' => $typeId,
            'start_date' => $start,
            'end_date' => $end,
            'half_day' => $halfDay && $start === $end ? 1 : 0,
            'days' => $days,
            'status' => $status,
            'note' => (int)$type['is_sensitive'] === 1 ? null : (mb_substr($note, 0, 500) ?: null), // keine Diagnosen speichern
            'substitute_id' => $substituteId,
            'created_at' => now(),
        ]);
        Audit::log('absence.requested', 'absence', $id, ['type' => $type['code'], 'days' => $days], $user);
        $who = $employee['first_name'] . ' ' . $employee['last_name'];
        $period = fmt_date($start) . ($end !== $start ? ' – ' . fmt_date($end) : '');
        if ($status === 'reported') {
            // Teamleitung erfährt nur „abwesend“, nie den Grund
            if ($employee['manager_id']) {
                Notify::employee((int)$employee['manager_id'], 'absence_reported', ['who' => $who, 'period' => $period], '/absences/calendar');
            }
        } else {
            Notify::approvers((int)$employee['id'], 'absences', 'absence_requested', ['who' => $who, 'period' => $period, 'days' => fmt_days($days)]);
        }
        return $id;
    }

    public static function decide(int $absenceId, bool $approve, string $note, array $user): string
    {
        $a = Db::one('SELECT a.*, t.code, t.is_sensitive FROM hr_absences a JOIN hr_absence_types t ON t.id = a.type_id WHERE a.id = ?', [$absenceId]);
        if (!$a || !in_array($a['status'], self::OPEN, true)) {
            throw new \DomainException('absence.not_open');
        }
        if (!Team::canApprove($user, (int)$a['employee_id'], 'absences')) {
            throw new \DomainException('error.forbidden');
        }
        $isHr = Permissions::can($user['role'], 'absences.approve_all');
        if (!$isHr && $a['status'] !== 'pending') {
            throw new \DomainException('error.forbidden');
        }
        if (!$approve) {
            $status = 'rejected';
        } elseif (!$isHr && Settings::get((int)$user['company_id'], 'absence.two_step') === '1') {
            $status = 'pending_hr';
        } else {
            $status = 'approved';
        }
        Db::update('hr_absences', ['status' => $status, 'decided_by' => $user['id'], 'decided_at' => now(),
            'decision_note' => mb_substr($note, 0, 500) ?: null], ['id' => $absenceId]);
        Audit::log('absence.' . $status, 'absence', $absenceId, [], $user);
        $period = fmt_date($a['start_date']) . ($a['end_date'] !== $a['start_date'] ? ' – ' . fmt_date($a['end_date']) : '');
        if ($status === 'pending_hr') {
            Notify::approvers((int)$a['employee_id'], 'absences', 'absence_requested', ['who' => implode(' ', Db::one('SELECT first_name, last_name FROM hr_employees WHERE id = ?', [$a['employee_id']]) ?? []), 'period' => $period, 'days' => fmt_days((float)$a['days'])]);
        } else {
            Notify::employee((int)$a['employee_id'], 'absence_' . $status, ['period' => $period, 'note' => $note], '/absences');
        }
        return $status;
    }

    public static function cancel(int $absenceId, array $user): void
    {
        $a = Db::one('SELECT * FROM hr_absences WHERE id = ?', [$absenceId]);
        if (!$a || (int)$a['employee_id'] !== (int)$user['employee_id']) {
            throw new \DomainException('error.forbidden');
        }
        // Bereits genehmigte, laufende/vergangene Abwesenheiten nur über HR
        if (!in_array($a['status'], self::OPEN, true) && !($a['status'] === 'approved' && $a['start_date'] > gmdate('Y-m-d'))) {
            throw new \DomainException('absence.cannot_cancel');
        }
        Db::update('hr_absences', ['status' => 'cancelled'], ['id' => $absenceId]);
        Audit::log('absence.cancelled', 'absence', $absenceId, [], $user);
    }

    /** Für Freigebende: Überschneidungen in derselben Abteilung (ohne Grund anzuzeigen). */
    public static function conflicts(array $absence): array
    {
        $dept = Db::value('SELECT department_id FROM hr_employees WHERE id = ?', [$absence['employee_id']]);
        if (!$dept) {
            return [];
        }
        return Db::all(
            "SELECT e.first_name, e.last_name, a.start_date, a.end_date FROM hr_absences a JOIN hr_employees e ON e.id = a.employee_id
              WHERE e.department_id = ? AND a.employee_id <> ? AND a.status IN ('approved','pending','pending_hr','reported')
                AND a.start_date <= ? AND a.end_date >= ? ORDER BY a.start_date",
            [$dept, $absence['employee_id'], $absence['end_date'], $absence['start_date']]);
    }

    /** Typ-Bezeichnung je nach Recht des Betrachters. */
    public static function label(array $row, array $viewer, string $locale): string
    {
        $own = (int)$row['employee_id'] === (int)$viewer['employee_id'];
        if ((int)($row['is_sensitive'] ?? 0) === 1 && !$own && !Permissions::can($viewer['role'], 'absences.see_type')) {
            return $locale === 'de' ? 'Abwesend' : 'Absent';
        }
        return $locale === 'de' ? $row['name_de'] : $row['name_en'];
    }
}
