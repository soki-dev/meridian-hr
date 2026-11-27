<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\View;
use Meridian\Domain\Expenses;
use Meridian\Domain\Files;

final class ExpenseController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $emp = $this->employee();
        View::render('expenses/index', [
            'title' => t('nav.expenses'),
            'mine' => $emp ? Db::all('SELECT * FROM hr_expense_reports WHERE employee_id = ? ORDER BY created_at DESC LIMIT 50', [$emp['id']]) : [],
            'trips' => $emp ? Db::all("SELECT t.* FROM hr_trips t WHERE t.employee_id = ? AND t.status = 'approved' AND t.start_date <= ?
                                         AND NOT EXISTS (SELECT 1 FROM hr_expense_reports r WHERE r.trip_id = t.id) ORDER BY t.start_date DESC", [$emp['id'], gmdate('Y-m-d', strtotime('+7 days'))]) : [],
            'payable' => can('expenses.pay') ? Db::all("SELECT r.*, e.first_name, e.last_name FROM hr_expense_reports r JOIN hr_employees e ON e.id = r.employee_id
                                                         WHERE r.company_id = ? AND r.status = 'approved' ORDER BY r.decided_at", [$u['company_id']]) : [],
        ]);
    }

    public function create(): void
    {
        $emp = $this->requireEmployee();
        $id = Expenses::create($emp, (int)input('trip_id') ?: null, input('title'), $this->user());
        redirect('/expenses/' . $id);
    }

    public function show(int $id): void
    {
        $u = $this->user();
        $r = $this->report($id);
        View::render('expenses/show', [
            'title' => $r['title'], 'r' => $r, 'editable' => Expenses::editable($r, $u),
            'canDecide' => $r['status'] === 'submitted' && \Meridian\Domain\Team::canApprove($u, (int)$r['employee_id'], 'expenses'),
            'canPay' => $r['status'] === 'approved' && can('expenses.pay'),
            'items' => Db::all('SELECT i.*, f.original_name FROM hr_expense_items i LEFT JOIN hr_files f ON f.id = i.file_id WHERE i.report_id = ? ORDER BY i.expense_date, i.id', [$id]),
            'days' => Db::all('SELECT * FROM hr_expense_days WHERE report_id = ? ORDER BY day', [$id]),
            'trip' => $r['trip_id'] ? Db::one('SELECT * FROM hr_trips WHERE id = ?', [$r['trip_id']]) : null,
            'emp' => Db::one('SELECT first_name, last_name FROM hr_employees WHERE id = ?', [$r['employee_id']]),
            'countries' => Db::all('SELECT DISTINCT country, label FROM hr_per_diem_rates WHERE company_id = ? ORDER BY label', [$u['company_id']]),
        ]);
    }

    public function addItem(int $id): void
    {
        $u = $this->user();
        $r = $this->report($id);
        if (!Expenses::editable($r, $u)) {
            $this->notFound();
        }
        $amount = (float)str_replace(',', '.', input('amount'));
        $date = input_date('expense_date');
        if ($amount <= 0 || !$date || input('description') === '') {
            flash(t('expense.item_invalid'), 'error');
            redirect('/expenses/' . $id);
        }
        $fileId = null;
        if (!empty($_FILES['receipt']['name'])) {
            try {
                $fileId = Files::storeUpload($_FILES['receipt'], ['company_id' => $u['company_id'], 'owner_type' => 'expense', 'owner_id' => $id,
                    'category' => 'other', 'title' => 'Beleg ' . input('description'), 'uploaded_by' => $u['id']]);
            } catch (\DomainException $e) {
                $this->domainError($e);
                redirect('/expenses/' . $id);
            }
        }
        $cur = in_array(input('currency'), Expenses::CURRENCIES, true) ? input('currency') : 'EUR';
        $orig = (float)str_replace(',', '.', input('original_amount'));
        Db::insert('hr_expense_items', ['report_id' => $id, 'expense_date' => $date,
            'category' => in_array(input('category'), Expenses::CATEGORIES, true) ? input('category') : 'other',
            'description' => mb_substr(input('description'), 0, 255), 'amount' => round($amount, 2),
            'original_amount' => $cur !== 'EUR' && $orig > 0 ? round($orig, 2) : null, 'original_currency' => $cur !== 'EUR' ? $cur : null,
            'file_id' => $fileId, 'created_at' => now()]);
        Expenses::recalc($id);
        redirect('/expenses/' . $id . '#items');
    }

    public function deleteItem(int $id): void
    {
        $u = $this->user();
        $item = Db::one('SELECT * FROM hr_expense_items WHERE id = ?', [$id]);
        $r = $item ? $this->report((int)$item['report_id']) : null;
        if (!$r || !Expenses::editable($r, $u)) {
            $this->notFound();
        }
        if ($item['file_id']) {
            Files::delete((int)$item['file_id']);
        }
        Db::run('DELETE FROM hr_expense_items WHERE id = ?', [$id]);
        Expenses::recalc((int)$r['id']);
        redirect('/expenses/' . $r['id'] . '#items');
    }

    public function saveDays(int $id): void
    {
        $u = $this->user();
        $r = $this->report($id);
        if (!Expenses::editable($r, $u)) {
            $this->notFound();
        }
        foreach (Db::all('SELECT id FROM hr_expense_days WHERE report_id = ?', [$id]) as $d) {
            $k = (int)$d['id'];
            if (isset($_POST['remove'][$k])) {
                Db::run('DELETE FROM hr_expense_days WHERE id = ?', [$k]);
                continue;
            }
            Db::update('hr_expense_days', [
                'kind' => ($_POST['kind'][$k] ?? '') === 'full' ? 'full' : 'partial',
                'breakfast' => isset($_POST['breakfast'][$k]) ? 1 : 0, 'lunch' => isset($_POST['lunch'][$k]) ? 1 : 0, 'dinner' => isset($_POST['dinner'][$k]) ? 1 : 0,
            ], ['id' => $k]);
        }
        $newDay = input_date('new_day');
        if ($newDay) {
            $country = strtoupper(substr(input('new_country', 'DE'), 0, 2));
            Db::insert('hr_expense_days', ['report_id' => $id, 'day' => $newDay, 'country' => $country ?: 'DE', 'kind' => input('new_kind') === 'full' ? 'full' : 'partial', 'amount' => 0]);
        }
        Expenses::recalc($id);
        redirect('/expenses/' . $id . '#days');
    }

    public function submit(int $id): void
    {
        try {
            Expenses::submit($id, $this->user());
            flash(t('expense.submitted'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        redirect('/expenses/' . $id);
    }

    public function decide(int $id): void
    {
        try {
            $s = Expenses::decide($id, input('decision') === 'approve', input('note'), $this->user());
            flash(t('expense.decided_' . $s));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        $this->back('/inbox');
    }

    public function paid(int $id): void
    {
        try {
            Expenses::markPaid($id, $this->user());
            flash(t('expense.paid_done'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        $this->back('/expenses');
    }

    /** CSV für Buchhaltung/Lohnbüro: freigegebene und ausgezahlte Abrechnungen eines Monats. */
    public function export(): void
    {
        require_cap('expenses.pay');
        $u = $this->user();
        $month = preg_match('/^\d{4}-\d{2}$/', input('month')) ? input('month') : gmdate('Y-m');
        $rows = Db::all("SELECT r.*, e.personnel_no, e.first_name, e.last_name, c.cost_center FROM hr_expense_reports r JOIN hr_employees e ON e.id = r.employee_id
                          LEFT JOIN hr_contracts c ON c.id = (SELECT MAX(c2.id) FROM hr_contracts c2 WHERE c2.employee_id = e.id)
                         WHERE r.company_id = ? AND r.status IN ('approved','paid') AND r.decided_at >= ? AND r.decided_at < ? ORDER BY e.last_name",
            [$u['company_id'], "$month-01 00:00:00", (new \DateTimeImmutable("$month-01"))->modify('+1 month')->format('Y-m-d 00:00:00')]);
        Audit::log('expense.exported', 'company', (int)$u['company_id'], ['month' => $month, 'rows' => count($rows)]);
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"spesen-$month.csv\"");
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Personalnummer', 'Nachname', 'Vorname', 'Kostenstelle', 'Abrechnung', 'Verpflegung (steuerfrei)', 'Belege', 'Gesamt', 'Status', 'Freigegeben am'], ';');
        foreach ($rows as $r) {
            fputcsv($out, [$r['personnel_no'], $r['last_name'], $r['first_name'], $r['cost_center'], $r['title'],
                number_format((float)$r['per_diem_total'], 2, ',', ''), number_format((float)$r['total'] - (float)$r['per_diem_total'], 2, ',', ''),
                number_format((float)$r['total'], 2, ',', ''), $r['status'], substr((string)$r['decided_at'], 0, 10)], ';');
        }
        fclose($out);
    }

    public function rates(): void
    {
        require_cap('expenses.pay');
        $u = $this->user();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $country = strtoupper(substr(input('country'), 0, 2));
            if (preg_match('/^[A-Z]{2}$/', $country) && input('label') !== '') {
                Db::insert('hr_per_diem_rates', ['company_id' => $u['company_id'], 'country' => $country, 'label' => mb_substr(input('label'), 0, 120),
                    'full_day' => max(0, (float)str_replace(',', '.', input('full_day'))), 'partial_day' => max(0, (float)str_replace(',', '.', input('partial_day'))),
                    'valid_from' => input_date('valid_from') ?? gmdate('Y-m-d')]);
                Audit::log('expense.rate_saved', 'company', (int)$u['company_id'], ['country' => $country]);
                flash(t('admin.saved'));
            }
            redirect('/expenses/rates');
        }
        View::render('expenses/rates', ['title' => t('expense.rates'),
            'rates' => Db::all('SELECT * FROM hr_per_diem_rates WHERE company_id = ? ORDER BY label, valid_from DESC', [$u['company_id']])]);
    }

    private function report(int $id): array
    {
        $r = Db::one('SELECT * FROM hr_expense_reports WHERE id = ?', [$id]);
        if (!$r || !Expenses::canView($r, $this->user())) {
            $this->notFound();
        }
        return $r;
    }
}
