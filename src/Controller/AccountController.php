<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Audit;
use Meridian\Core\Crypto;
use Meridian\Core\Db;
use Meridian\Core\I18n;
use Meridian\Core\RateLimit;
use Meridian\Core\Totp;
use Meridian\Core\View;
use Meridian\Domain\Accounts;

/** Mein Konto: Sprache, Benachrichtigungen, Passwort, Zwei-Faktor-Anmeldung. */
final class AccountController
{
    use Concerns;

    public function index(): void
    {
        $u = $this->user();
        $row = Db::one('SELECT * FROM hr_users WHERE id = ?', [$u['id']]);
        $secret = null;
        if (!(int)$row['totp_enabled']) {
            $_SESSION['totp_setup'] ??= Totp::newSecret();
            $secret = $_SESSION['totp_setup'];
        }
        View::render('account', [
            'title' => t('nav.account'), 'row' => $row, 'secret' => $secret,
            'uri' => $secret ? Totp::uri($secret, $row['email'], preg_replace('/\s*\(Demo\)$/', '', (string)Db::value('SELECT name FROM hr_companies WHERE id = ?', [$u['company_id']])) ?: 'Meridian HR') : null,
            'required' => Accounts::twoFactorRequired((int)$u['company_id'], $u['role']),
            'recovery' => $_SESSION['show_recovery'] ?? null,
            'recoveryLeft' => count(json_decode((string)$row['recovery_codes'], true) ?: []),
            'minLength' => Accounts::minLength((int)$u['company_id']),
            'devices' => AppController::devices((int)$u['id'], (int)$u['company_id']),
            'apk' => AppController::apkUrl(),
        ]);
        unset($_SESSION['show_recovery']);
    }

    public function preferences(): void
    {
        $u = $this->user();
        $locale = in_array(input('locale'), I18n::LOCALES, true) ? input('locale') : 'de';
        Db::update('hr_users', ['locale' => $locale, 'notify_email' => input('notify_email') === '1' ? 1 : 0,
            'notify_push' => input('notify_push') === '1' ? 1 : 0], ['id' => $u['id']]);
        $_SESSION['locale'] = $locale;
        flash(I18n::with($locale, fn() => t('admin.saved')));
        redirect('/account');
    }

    public function password(): void
    {
        $u = $this->user();
        $row = Db::one('SELECT password_hash, email FROM hr_users WHERE id = ?', [$u['id']]);
        if (!password_verify((string)($_POST['current'] ?? ''), $row['password_hash'])) {
            flash(t('password.wrong_current'), 'error');
            redirect('/account#password');
        }
        $new = (string)($_POST['new'] ?? '');
        if ($new !== (string)($_POST['repeat'] ?? '')) {
            flash(t('password.mismatch'), 'error');
            redirect('/account#password');
        }
        try {
            Accounts::validatePassword((int)$u['company_id'], $new, $row['email']);
        } catch (\DomainException $e) {
            flash(t($e->getMessage(), ['n' => Accounts::minLength((int)$u['company_id'])]), 'error');
            redirect('/account#password');
        }
        Accounts::setPassword((int)$u['id'], $new);
        session_regenerate_id(true);
        Audit::log('password.changed', 'user', (int)$u['id']);
        flash(t('password.changed'));
        redirect('/account');
    }

    public function enable2fa(): void
    {
        $u = $this->user();
        $secret = $_SESSION['totp_setup'] ?? null;
        if (!$secret || Totp::verify($secret, input('code')) === null) {
            flash(t('2fa.wrong_code'), 'error');
            redirect('/account#twofa');
        }
        [$plain, $hashes] = Totp::recoveryCodes();
        Db::update('hr_users', ['totp_secret' => Crypto::encrypt($secret), 'totp_enabled' => 1, 'recovery_codes' => json_encode($hashes)], ['id' => $u['id']]);
        unset($_SESSION['totp_setup']);
        $_SESSION['show_recovery'] = $plain;
        Audit::log('2fa.enabled', 'user', (int)$u['id']);
        flash(t('2fa.enabled'));
        redirect('/account#twofa');
    }

    public function disable2fa(): void
    {
        $u = $this->user();
        if (Accounts::twoFactorRequired((int)$u['company_id'], $u['role'])) {
            flash(t('2fa.required_cannot_disable'), 'error');
            redirect('/account#twofa');
        }
        $row = Db::one('SELECT password_hash FROM hr_users WHERE id = ?', [$u['id']]);
        if (!password_verify((string)($_POST['current'] ?? ''), $row['password_hash'])) {
            flash(t('password.wrong_current'), 'error');
            redirect('/account#twofa');
        }
        Db::update('hr_users', ['totp_secret' => null, 'totp_enabled' => 0, 'recovery_codes' => null], ['id' => $u['id']]);
        Audit::log('2fa.disabled', 'user', (int)$u['id']);
        flash(t('2fa.disabled'));
        redirect('/account');
    }

    public function newRecovery(): void
    {
        $u = $this->user();
        if (!(int)Db::value('SELECT totp_enabled FROM hr_users WHERE id = ?', [$u['id']])) {
            redirect('/account');
        }
        [$plain, $hashes] = Totp::recoveryCodes();
        Db::update('hr_users', ['recovery_codes' => json_encode($hashes)], ['id' => $u['id']]);
        $_SESSION['show_recovery'] = $plain;
        Audit::log('2fa.recovery_renewed', 'user', (int)$u['id']);
        redirect('/account#twofa');
    }

    // ----- Ohne Login: Passwort vergessen / Einladung annehmen -----

    public function forgotForm(): void
    {
        View::render('password_forgot', ['sent' => false, 'mail' => Accounts::mailAvailable()], 'layout_bare');
    }

    public function forgot(): void
    {
        if (RateLimit::hit('reset', 5, 3600)) {
            Accounts::requestReset(input('email'));
        }
        View::render('password_forgot', ['sent' => true, 'mail' => true], 'layout_bare');
    }

    public function resetForm(): void
    {
        $invite = input('invite') === '1';
        $tok = Accounts::findToken(input('token'), $invite ? 'invite' : 'reset');
        View::render('password_reset', ['valid' => (bool)$tok, 'token' => input('token'), 'invite' => $invite, 'error' => null,
            'email' => $tok['email'] ?? '', 'minLength' => $tok ? Accounts::minLength((int)$tok['company_id']) : 10], 'layout_bare');
    }

    public function reset(): void
    {
        $invite = input('invite') === '1';
        $tok = Accounts::findToken(input('token'), $invite ? 'invite' : 'reset');
        $render = fn(?string $err) => View::render('password_reset', ['valid' => (bool)$tok, 'token' => input('token'), 'invite' => $invite,
            'error' => $err, 'email' => $tok['email'] ?? '', 'minLength' => $tok ? Accounts::minLength((int)$tok['company_id']) : 10], 'layout_bare');
        if (!$tok) {
            $render(null);
            return;
        }
        $new = (string)($_POST['new'] ?? '');
        if ($new !== (string)($_POST['repeat'] ?? '')) {
            $render(t('password.mismatch'));
            return;
        }
        try {
            Accounts::validatePassword((int)$tok['company_id'], $new, $tok['email']);
        } catch (\DomainException $e) {
            $render(t($e->getMessage(), ['n' => Accounts::minLength((int)$tok['company_id'])]));
            return;
        }
        Accounts::setPassword((int)$tok['user_id'], $new);
        Audit::log($invite ? 'user.invite_accepted' : 'password.reset', 'user', (int)$tok['user_id'], [], ['id' => (int)$tok['user_id'], 'company_id' => (int)$tok['company_id']]);
        flash(t($invite ? 'password.invite_done' : 'password.reset_done'));
        redirect('/login');
    }
}
