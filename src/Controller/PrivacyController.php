<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\Settings;
use Meridian\Core\View;
use Meridian\Domain\Employees;
use Meridian\Domain\Permissions;

/** Transparenzseite: Was sehen andere gerade von mir, wer darf was, welche Fristen gelten? */
final class PrivacyController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $emp = $this->employee();
        $cid = (int)$u['company_id'];
        $settings = [];
        foreach (Settings::DEFAULTS as $k => $_) {
            $settings[$k] = Settings::get($cid, $k);
        }
        View::render('privacy', [
            'title' => t('nav.privacy'),
            'emp' => $emp,
            'presence' => $emp ? Db::one('SELECT p.*, l.name AS location FROM hr_presence p LEFT JOIN hr_locations l ON l.id = p.location_id WHERE p.employee_id = ?', [$emp['id']]) : null,
            'matrix' => Permissions::matrix(),
            'settings' => $settings,
            'accessLog' => $emp ? Db::all('SELECT a.area, a.created_at, u.role FROM hr_access_log a JOIN hr_users u ON u.id = a.user_id
                                            WHERE a.employee_id = ? ORDER BY a.id DESC LIMIT 15', [$emp['id']]) : [],
        ]);
    }

    public function consent(): void
    {
        $emp = $this->requireEmployee();
        $value = input('city_consent') === '1' ? 1 : 0;
        Db::update('hr_employees', ['city_consent' => $value, 'updated_at' => now()], ['id' => $emp['id']]);
        Audit::log($value ? 'consent.city_given' : 'consent.city_withdrawn', 'employee', (int)$emp['id']);
        flash(t($value ? 'privacy.consent_given' : 'privacy.consent_withdrawn'));
        redirect('/privacy');
    }

    /** Auskunft nach Art. 15 DSGVO als JSON-Download. */
    public function export(): void
    {
        $emp = $this->requireEmployee();
        Audit::log('privacy.export', 'employee', (int)$emp['id']);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="meine-daten.json"');
        echo json_encode(Employees::export((int)$emp['id'], $this->user()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
