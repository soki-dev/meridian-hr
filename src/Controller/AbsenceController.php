<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Db;
use Meridian\Core\I18n;
use Meridian\Core\View;
use Meridian\Domain\Absences;
use Meridian\Domain\Holidays;
use Meridian\Domain\Team;
use Meridian\Domain\VacationCalculator;

final class AbsenceController
{
    use Concerns;

    public function index(): void
    {
        $emp = $this->requireEmployee();
        $year = (int)gmdate('Y');
        $loc = $emp['location_id'] ? Db::one('SELECT country, region FROM hr_locations WHERE id = ?', [$emp['location_id']]) : null;
        View::render('absences', [
            'title' => t('nav.absences'),
            'types' => Absences::types((int)$emp['company_id']),
            'balance' => VacationCalculator::balance((int)$emp['id'], $year),
            'mine' => Db::all('SELECT a.*, t.name_de, t.name_en, t.color, t.is_sensitive FROM hr_absences a JOIN hr_absence_types t ON t.id = a.type_id
                                WHERE a.employee_id = ? ORDER BY a.start_date DESC LIMIT 30', [$emp['id']]),
            'colleagues' => Db::all("SELECT id, first_name, last_name FROM hr_employees WHERE company_id = ? AND department_id = ? AND id <> ? AND status <> 'left' ORDER BY last_name",
                [$emp['company_id'], $emp['department_id'] ?? 0, $emp['id']]),
            'holidays' => array_filter(Holidays::forYear($year, $loc['country'] ?? 'DE', $loc['region'] ?? null), fn($d) => $d >= gmdate('Y-m-d'), ARRAY_FILTER_USE_KEY),
        ]);
    }

    public function store(): void
    {
        $emp = $this->requireEmployee();
        $start = input_date('start_date');
        $end = input_date('end_date') ?? $start;
        if (!$start) {
            flash(t('absence.invalid_range'), 'error');
            $this->back('/absences');
        }
        $sub = (int)input('substitute_id') ?: null;
        if ($sub && (int)Db::value('SELECT company_id FROM hr_employees WHERE id = ?', [$sub]) !== (int)$emp['company_id']) {
            $sub = null;
        }
        try {
            $id = Absences::request($emp, (int)input('type_id'), $start, $end, input('half_day') === '1', input('note'), $sub, $this->user());
            $status = Db::value('SELECT status FROM hr_absences WHERE id = ?', [$id]);
            flash(t($status === 'reported' ? 'absence.reported' : 'absence.requested'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        $this->back('/absences');
    }

    public function cancel(int $id): void
    {
        try {
            Absences::cancel($id, $this->user());
            flash(t('absence.cancelled'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        $this->back('/absences');
    }

    /** Team-Kalender: 4 Wochen ab Montag. Sensible Arten erscheinen nur als „abwesend“. */
    public function calendar(): void
    {
        $u = $this->user();
        $ids = Team::visibleEmployeeIds($u);
        $emp = $this->employee();
        // Mitarbeitende sehen ihre Abteilung (ohne Art), Teamleitung ihr Team, HR alle bzw. gefiltert
        if ($ids !== null && count($ids) <= 1 && $emp && $emp['department_id']) {
            $ids = array_map('intval', array_column(Db::all("SELECT id FROM hr_employees WHERE department_id = ? AND status <> 'left'", [$emp['department_id']]), 'id'));
            $restricted = true;
        }
        $deptFilter = (int)input('department');
        $start = new \DateTimeImmutable(input_date('from') ?? 'monday this week');
        $start = $start->modify('monday this week');
        $end = $start->modify('+27 days');
        $where = 'e.company_id = ? AND e.status <> \'left\'';
        $params = [$u['company_id']];
        if ($ids !== null) {
            $where .= ' AND e.id IN (' . Db::in($ids) . ')';
            $params = array_merge($params, $ids ?: [0]);
        }
        if ($deptFilter) {
            $where .= ' AND e.department_id = ?';
            $params[] = $deptFilter;
        }
        $people = Db::all("SELECT e.id, e.first_name, e.last_name, d.name AS department FROM hr_employees e LEFT JOIN hr_departments d ON d.id = e.department_id
                            WHERE $where ORDER BY d.name, e.last_name LIMIT 200", $params);
        $pids = array_map(fn($p) => (int)$p['id'], $people);
        $rows = $pids ? Db::all(
            "SELECT a.*, t.name_de, t.name_en, t.color, t.is_sensitive FROM hr_absences a JOIN hr_absence_types t ON t.id = a.type_id
              WHERE a.employee_id IN (" . Db::in($pids) . ") AND a.status IN ('approved','reported','pending','pending_hr')
                AND a.start_date <= ? AND a.end_date >= ?", array_merge($pids, [$end->format('Y-m-d'), $start->format('Y-m-d')])) : [];
        $cells = [];
        foreach ($rows as $r) {
            $label = Absences::label($r, $u, I18n::locale());
            $hidden = $label !== (I18n::locale() === 'de' ? $r['name_de'] : $r['name_en']) || !empty($restricted) && (int)$r['employee_id'] !== (int)$u['employee_id'];
            for ($d = new \DateTimeImmutable($r['start_date']); $d <= new \DateTimeImmutable($r['end_date']); $d = $d->modify('+1 day')) {
                $cells[$r['employee_id']][$d->format('Y-m-d')] = [
                    'label' => $hidden ? t('absence.absent') : $label,
                    'color' => $hidden ? '#8a94a6' : $r['color'],
                    'pending' => in_array($r['status'], Absences::OPEN, true),
                ];
            }
        }
        View::render('calendar', [
            'title' => t('nav.calendar'), 'wide' => true, 'people' => $people, 'cells' => $cells, 'start' => $start, 'end' => $end,
            'departments' => $ids === null ? Db::all('SELECT id, name FROM hr_departments WHERE company_id = ? ORDER BY name', [$u['company_id']]) : [],
            'deptFilter' => $deptFilter,
            'holidays' => Holidays::forYear((int)$start->format('Y')) + Holidays::forYear((int)$end->format('Y')),
        ]);
    }
}
