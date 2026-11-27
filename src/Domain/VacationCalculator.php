<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Db;

final class VacationCalculator
{
    /** Arbeitstage (Mo–Fr ohne Feiertage) im Zeitraum, inklusive Start und Ende. */
    public static function workingDays(string $start, string $end, string $country = 'DE', ?string $region = null, bool $halfDay = false): float
    {
        $from = new \DateTimeImmutable($start);
        $to = new \DateTimeImmutable($end);
        if ($to < $from) {
            return 0.0;
        }
        $days = 0;
        $holidays = [];
        for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
            $y = (int)$d->format('Y');
            $holidays[$y] ??= Holidays::forYear($y, $country, $region);
            if ((int)$d->format('N') <= 5 && !isset($holidays[$y][$d->format('Y-m-d')])) {
                $days++;
            }
        }
        if ($halfDay && $days === 1) {
            return 0.5;
        }
        return (float)$days;
    }

    /** Urlaubskonto für ein Kalenderjahr. */
    public static function balance(int $employeeId, int $year): array
    {
        $contract = Db::one('SELECT vacation_days, start_date, end_date FROM hr_contracts WHERE employee_id = ? ORDER BY start_date DESC LIMIT 1', [$employeeId]);
        $entitlement = (float)($contract['vacation_days'] ?? 0);
        // Anteilig bei Eintritt/Austritt im Jahr (1/12 je vollem Monat, kaufmännisch gerundet auf halbe Tage)
        if ($contract) {
            $months = self::monthsEmployed($contract['start_date'], $contract['end_date'], $year);
            if ($months < 12) {
                $entitlement = round($entitlement * $months / 12 * 2) / 2;
            }
        }
        $rows = Db::all(
            "SELECT a.days, a.status FROM hr_absences a JOIN hr_absence_types t ON t.id = a.type_id
              WHERE a.employee_id = ? AND t.counts_vacation = 1 AND a.status IN ('pending','pending_hr','approved')
                AND a.start_date >= ? AND a.start_date <= ?",
            [$employeeId, "$year-01-01", "$year-12-31"]);
        $taken = 0.0;
        $planned = 0.0;
        foreach ($rows as $r) {
            if ($r['status'] === 'approved') {
                $taken += (float)$r['days'];
            } else {
                $planned += (float)$r['days'];
            }
        }
        return [
            'entitlement' => $entitlement,
            'approved' => $taken,
            'pending' => $planned,
            'remaining' => $entitlement - $taken - $planned,
        ];
    }

    public static function monthsEmployed(string $start, ?string $end, int $year): int
    {
        $from = max(new \DateTimeImmutable($start), new \DateTimeImmutable("$year-01-01"));
        $to = min($end ? new \DateTimeImmutable($end) : new \DateTimeImmutable("$year-12-31"), new \DateTimeImmutable("$year-12-31"));
        if ($to < $from) {
            return 0;
        }
        $months = 0;
        for ($m = 1; $m <= 12; $m++) {
            $first = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $m));
            $last = $first->modify('last day of this month');
            if ($from <= $first && $to >= $last) {
                $months++;
            }
        }
        return $months;
    }
}
