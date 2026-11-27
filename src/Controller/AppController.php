<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Core\Settings;
use Meridian\Domain\Push;

/** Verwaltung → App & Push sowie eigene Geräte im Konto. */
final class AppController
{
    use Concerns;

    /** Firebase-Konfiguration speichern (öffentliche App-Werte + Dienstkonto). */
    public function save(): void
    {
        require_cap('admin.settings');
        $cid = (int)$this->user()['company_id'];
        $client = [];
        foreach (['api_key', 'app_id', 'project_id', 'sender_id'] as $k) {
            $client[$k] = preg_replace('/[^A-Za-z0-9:._-]/', '', input('fcm_' . $k));
        }
        $json = trim(input('service_account'));
        if (!empty($_FILES['service_account_file']['tmp_name']) && is_uploaded_file($_FILES['service_account_file']['tmp_name'])) {
            $json = (string)file_get_contents($_FILES['service_account_file']['tmp_name'], false, null, 0, 20000);
        }
        try {
            if ($json !== '') {
                Push::saveServiceAccount($cid, $json);
                $sa = json_decode($json, true);
                $client['project_id'] = $client['project_id'] ?: (string)$sa['project_id'];
            }
            Settings::set($cid, 'push.client', array_filter($client) ? json_encode($client) : '');
            Audit::log('push.configured', 'company', $cid, ['project' => $client['project_id'], 'service_account' => $json !== '']);
            flash(t('admin.saved'));
        } catch (\DomainException $e) {
            $this->domainError($e);
        }
        redirect('/admin#app');
    }

    public function remove(): void
    {
        require_cap('admin.settings');
        $cid = (int)$this->user()['company_id'];
        foreach (['push.client', 'push.service_account', 'push.access_token'] as $k) {
            Settings::set($cid, $k, '');
        }
        Audit::log('push.removed', 'company', $cid);
        flash(t('app.push_removed'));
        redirect('/admin#app');
    }

    public function test(): void
    {
        require_cap('admin.settings');
        try {
            $n = Push::test($this->user());
            flash($n ? t('app.push_test_ok', ['n' => $n]) : t('app.push_test_none'), $n ? 'ok' : 'warn');
        } catch (\RuntimeException $e) {
            flash(t('app.push_test_failed') . ' ' . $e->getMessage(), 'error');
        }
        redirect('/admin#app');
    }

    /** Gerät abmelden: Verwaltung (alle Geräte der Firma) oder eigenes Gerät. */
    public function revoke(int $id): void
    {
        $u = $this->user();
        $t = Db::one('SELECT t.*, u.company_id FROM hr_api_tokens t JOIN hr_users u ON u.id = t.user_id WHERE t.id = ?', [$id]);
        $own = $t && (int)$t['user_id'] === (int)$u['id'];
        if (!$t || (!$own && !(can('admin.users') && (int)$t['company_id'] === (int)$u['company_id']))) {
            $this->notFound();
        }
        Db::update('hr_api_tokens', ['revoked_at' => now(), 'push_token' => null], ['id' => $id]);
        Audit::log('device.revoked', 'user', (int)$t['user_id'], ['device' => $t['device_name']]);
        flash(t('app.device_revoked'));
        $this->back($own ? '/account#devices' : '/admin#app');
    }

    /** Download-Adresse der mitgelieferten APK oder null. */
    public static function apkUrl(): ?string
    {
        return is_file(MERIDIAN_ROOT . '/public/app/meridian-hr.apk') ? absolute_url('/app/meridian-hr.apk') : null;
    }

    /** Für Konto- und Verwaltungsseite. */
    public static function devices(?int $userId, int $companyId): array
    {
        $sql = 'SELECT t.id, t.device_name, t.app_version, t.created_at, t.last_used_at, t.push_token IS NOT NULL AS push, u.email, e.first_name, e.last_name
                  FROM hr_api_tokens t JOIN hr_users u ON u.id = t.user_id LEFT JOIN hr_employees e ON e.id = u.employee_id
                 WHERE u.company_id = ? AND t.revoked_at IS NULL AND t.expires_at > ?';
        $params = [$companyId, now()];
        if ($userId) {
            $sql .= ' AND t.user_id = ?';
            $params[] = $userId;
        }
        return Db::all($sql . ' ORDER BY t.last_used_at DESC', $params);
    }
}
