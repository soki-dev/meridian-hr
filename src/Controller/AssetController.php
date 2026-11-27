<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\View;

/** Equipment: wer hat was – Grundlage für die Rückgabe beim Offboarding. */
final class AssetController
{
    use Concerns;

    public const TYPES = ['laptop', 'phone', 'monitor', 'key', 'card', 'vehicle', 'other'];

    public function index(): void
    {
        require_cap('assets.manage');
        $u = $this->user();
        $filter = input('filter');
        $where = 'a.company_id = ?';
        if ($filter === 'free') {
            $where .= ' AND a.employee_id IS NULL';
        } elseif ($filter === 'issued') {
            $where .= ' AND a.employee_id IS NOT NULL';
        }
        View::render('assets', ['title' => t('nav.assets'), 'filter' => $filter,
            'assets' => Db::all("SELECT a.*, e.first_name, e.last_name, e.status AS emp_status, e.exit_date FROM hr_assets a LEFT JOIN hr_employees e ON e.id = a.employee_id
                                  WHERE $where ORDER BY a.type, a.label", [$u['company_id']]),
            'employees' => Db::all("SELECT id, first_name, last_name FROM hr_employees WHERE company_id = ? AND status <> 'left' ORDER BY last_name", [$u['company_id']])]);
    }

    public function store(): void
    {
        require_cap('assets.manage');
        $u = $this->user();
        if (input('label') === '') {
            flash(t('admin.invalid'), 'error');
            redirect('/assets');
        }
        $id = Db::insert('hr_assets', ['company_id' => $u['company_id'], 'type' => in_array(input('type'), self::TYPES, true) ? input('type') : 'other',
            'label' => mb_substr(input('label'), 0, 190), 'serial_no' => mb_substr(input('serial_no'), 0, 120) ?: null,
            'note' => mb_substr(input('note'), 0, 255) ?: null, 'created_at' => now()]);
        Audit::log('asset.created', 'asset', $id);
        if ((int)input('employee_id')) {
            $this->assign($id, (int)input('employee_id'));
        }
        flash(t('admin.saved'));
        redirect('/assets');
    }

    public function move(int $id): void
    {
        require_cap('assets.manage');
        $this->assign($id, (int)input('employee_id') ?: null);
        flash(t('admin.saved'));
        $this->back('/assets');
    }

    private function assign(int $assetId, ?int $employeeId): void
    {
        $u = $this->user();
        $a = Db::one('SELECT * FROM hr_assets WHERE id = ? AND company_id = ?', [$assetId, $u['company_id']]);
        if (!$a || ($employeeId && (int)Db::value('SELECT company_id FROM hr_employees WHERE id = ?', [$employeeId]) !== (int)$u['company_id'])) {
            $this->notFound();
        }
        if ($a['employee_id']) {
            Db::insert('hr_asset_log', ['asset_id' => $assetId, 'employee_id' => $a['employee_id'], 'action' => 'returned', 'user_id' => $u['id'], 'created_at' => now()]);
        }
        Db::update('hr_assets', ['employee_id' => $employeeId, 'issued_at' => $employeeId ? gmdate('Y-m-d') : null], ['id' => $assetId]);
        if ($employeeId) {
            Db::insert('hr_asset_log', ['asset_id' => $assetId, 'employee_id' => $employeeId, 'action' => 'issued', 'user_id' => $u['id'], 'created_at' => now()]);
        }
        Audit::log($employeeId ? 'asset.issued' : 'asset.returned', 'asset', $assetId, ['employee_id' => $employeeId ?? $a['employee_id']]);
    }
}
