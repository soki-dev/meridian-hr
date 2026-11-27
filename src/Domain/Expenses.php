<?php
declare(strict_types=1);

namespace Meridian\Domain;

use Meridian\Core\Audit;
use Meridian\Core\Db;

/**
 * Reisekosten & Spesen. Verpflegungspauschalen nach deutschem Muster:
 * An-/Abreisetag bzw. > 8 h = Teilpauschale, 24 h = volle Pauschale; gestellte Mahlzeiten kürzen
 * (Frühstück 20 %, Mittag- und Abendessen je 40 % der vollen Tagespauschale).
 * Die Sätze sind je Firma pflegbar (Verwaltung) – bitte mit den aktuellen BMF-Werten abgleichen.
 */
final class Expenses
{
    public const CATEGORIES = ['transport', 'hotel', 'meals', 'other'];
    public const CURRENCIES = ['EUR', 'CHF', 'USD', 'GBP', 'BRL', 'SGD', 'JPY', 'CAD', 'ARS'];

    /** Beispielsätze (Stand der Daten im Repository, ohne Gewähr) – werden beim Installieren angelegt. */
    public const DEFAULT_RATES = [
        ['DE', 'Deutschland', 28, 14], ['AT', 'Österreich', 50, 33], ['CH', 'Schweiz', 64, 43], ['FR', 'Frankreich', 53, 36],
        ['NL', 'Niederlande', 47, 32], ['PT', 'Portugal', 32, 21], ['ES', 'Spanien', 34, 23], ['IT', 'Italien', 42, 28],
        ['GB', 'Vereinigtes Königreich', 66, 44], ['US', 'USA', 59, 40], ['CA', 'Kanada', 54, 36], ['BR', 'Brasilien', 46, 31],
        ['AR', 'Argentinien', 35, 24], ['SG', 'Singapur', 71, 48], ['JP', 'Japan', 50, 33],
    ];

    public static function seedRates(int $companyId): void
    {
        foreach (self::DEFAULT_RATES as [$c, $label, $full, $partial]) {
            Db::insert('hr_per_diem_rates', ['company_id' => $companyId, 'country' => $c, 'label' => $label, 'full_day' => $full, 'partial_day' => $partial, 'valid_from' => '2025-01-01']);
        }
    }

    public static function rate(int $companyId, string $country, string $date): array
    {
        $r = Db::one('SELECT full_day, partial_day FROM hr_per_diem_rates WHERE company_id = ? AND country = ? AND valid_from <= ? ORDER BY valid_from DESC LIMIT 1', [$companyId, $country, $date])
            ?? Db::one("SELECT full_day, partial_day FROM hr_per_diem_rates WHERE company_id = ? AND country = 'DE' ORDER BY valid_from DESC LIMIT 1", [$companyId]);
        return ['full' => (float)($r['full_day'] ?? 28), 'partial' => (float)($r['partial_day'] ?? 14)];
    }

    /** Pauschale eines Tages nach Kürzung, nie negativ. */
    public static function dayAmount(array $rate, string $kind, bool $breakfast, bool $lunch, bool $dinner): float
    {
        $base = $kind === 'full' ? $rate['full'] : $rate['partial'];
        $cut = ($breakfast ? 0.2 : 0) * $rate['full'] + ($lunch ? 0.4 : 0) * $rate['full'] + ($dinner ? 0.4 : 0) * $rate['full'];
        return round(max(0, $base - $cut), 2);
    }

    public static function canView(array $report, array $user): bool
    {
        if ((int)$report['company_id'] !== (int)$user['company_id']) {
            return false;
        }
        return (int)$report['employee_id'] === (int)$user['employee_id']
            || Team::canApprove($user, (int)$report['employee_id'], 'expenses')
            || Permissions::can($user['role'], 'expenses.pay');
    }

    public static function create(array $employee, ?int $tripId, string $title, array $user): int
    {
        $trip = $tripId ? Db::one("SELECT * FROM hr_trips WHERE id = ? AND employee_id = ? AND status = 'approved'", [$tripId, $employee['id']]) : null;
        $id = Db::insert('hr_expense_reports', ['company_id' => (int)$employee['company_id'], 'employee_id' => (int)$employee['id'], 'trip_id' => $trip['id'] ?? null,
            'title' => mb_substr($title ?: ($trip ? $trip['destination_city'] . ': ' . $trip['purpose'] : 'Spesen'), 0, 190),
            'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        if ($trip) {
            // Verpflegungstage vorbelegen: An- und Abreisetag Teilpauschale, dazwischen voll
            $start = new \DateTimeImmutable($trip['start_date']);
            $end = new \DateTimeImmutable($trip['end_date']);
            for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
                $kind = ($d == $start || $d == $end) ? 'partial' : 'full';
                Db::insert('hr_expense_days', ['report_id' => $id, 'day' => $d->format('Y-m-d'), 'country' => $trip['destination_country'], 'kind' => $kind, 'amount' => 0]);
            }
        }
        self::recalc($id);
        Audit::log('expense.created', 'expense', $id, [], $user);
        return $id;
    }

    public static function recalc(int $reportId): array
    {
        $r = Db::one('SELECT company_id FROM hr_expense_reports WHERE id = ?', [$reportId]);
        $perDiem = 0.0;
        foreach (Db::all('SELECT * FROM hr_expense_days WHERE report_id = ?', [$reportId]) as $d) {
            $amount = self::dayAmount(self::rate((int)$r['company_id'], $d['country'], $d['day']), $d['kind'], (bool)$d['breakfast'], (bool)$d['lunch'], (bool)$d['dinner']);
            Db::update('hr_expense_days', ['amount' => $amount], ['id' => $d['id']]);
            $perDiem += $amount;
        }
        $items = (float)Db::value('SELECT COALESCE(SUM(amount), 0) FROM hr_expense_items WHERE report_id = ?', [$reportId]);
        Db::update('hr_expense_reports', ['per_diem_total' => round($perDiem, 2), 'total' => round($perDiem + $items, 2), 'updated_at' => now()], ['id' => $reportId]);
        return ['per_diem' => round($perDiem, 2), 'items' => $items, 'total' => round($perDiem + $items, 2)];
    }

    public static function editable(array $report, array $user): bool
    {
        return (int)$report['employee_id'] === (int)$user['employee_id'] && in_array($report['status'], ['draft', 'rejected'], true);
    }

    public static function submit(int $id, array $user): void
    {
        $r = Db::one('SELECT * FROM hr_expense_reports WHERE id = ?', [$id]);
        if (!$r || !self::editable($r, $user)) {
            throw new \DomainException('error.forbidden');
        }
        $totals = self::recalc($id);
        if ($totals['total'] <= 0) {
            throw new \DomainException('expense.empty');
        }
        Db::update('hr_expense_reports', ['status' => 'submitted', 'submitted_at' => now(), 'decision_note' => null], ['id' => $id]);
        Audit::log('expense.submitted', 'expense', $id, ['total' => $totals['total']], $user);
        $emp = Db::one('SELECT first_name, last_name FROM hr_employees WHERE id = ?', [$r['employee_id']]);
        Notify::approvers((int)$r['employee_id'], 'expenses', 'expense_submitted', ['who' => $emp['first_name'] . ' ' . $emp['last_name'],
            'title' => $r['title'], 'amount' => self::money($totals['total'])], '/expenses/' . $id);
    }

    public static function decide(int $id, bool $approve, string $note, array $user): string
    {
        $r = Db::one("SELECT * FROM hr_expense_reports WHERE id = ? AND status = 'submitted'", [$id]);
        if (!$r || !Team::canApprove($user, (int)$r['employee_id'], 'expenses')) {
            throw new \DomainException('error.forbidden');
        }
        $status = $approve ? 'approved' : 'rejected';
        Db::update('hr_expense_reports', ['status' => $status, 'decided_by' => (int)$user['id'], 'decided_at' => now(), 'decision_note' => mb_substr($note, 0, 255) ?: null], ['id' => $id]);
        Audit::log('expense.' . $status, 'expense', $id, [], $user);
        Notify::employee((int)$r['employee_id'], 'expense_' . $status, ['title' => $r['title'], 'amount' => self::money((float)$r['total']), 'note' => $note], '/expenses/' . $id);
        return $status;
    }

    public static function markPaid(int $id, array $user): void
    {
        $r = Db::one("SELECT * FROM hr_expense_reports WHERE id = ? AND status = 'approved' AND company_id = ?", [$id, $user['company_id']]);
        if (!$r || !Permissions::can($user['role'], 'expenses.pay')) {
            throw new \DomainException('error.forbidden');
        }
        Db::update('hr_expense_reports', ['status' => 'paid', 'paid_at' => now()], ['id' => $id]);
        Audit::log('expense.paid', 'expense', $id, [], $user);
        Notify::employee((int)$r['employee_id'], 'expense_paid', ['title' => $r['title'], 'amount' => self::money((float)$r['total'])], '/expenses/' . $id);
    }

    public static function money(float $v): string
    {
        return number_format($v, 2, ',', '.') . ' €';
    }
}
