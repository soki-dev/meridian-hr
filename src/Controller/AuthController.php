<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Core\Auth;
use Meridian\Core\Db;
use Meridian\Core\I18n;
use Meridian\Core\View;

final class AuthController
{
    public function form(): void
    {
        if (Auth::user()) {
            redirect('/');
        }
        $demo = (bool)Db::value("SELECT COUNT(*) FROM hr_users WHERE email LIKE '%@demo.test'");
        View::render('login', ['demo' => $demo, 'error' => null], 'layout_bare');
    }

    public function login(): void
    {
        if (Auth::attempt(input('email'), (string)($_POST['password'] ?? ''))) {
            redirect('/');
        }
        $demo = (bool)Db::value("SELECT COUNT(*) FROM hr_users WHERE email LIKE '%@demo.test'");
        http_response_code(422);
        View::render('login', ['demo' => $demo, 'error' => t('login.failed'), 'email' => input('email')], 'layout_bare');
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('/login');
    }

    public function locale(): void
    {
        $loc = input('locale');
        if (in_array($loc, I18n::LOCALES, true)) {
            $_SESSION['locale'] = $loc;
            if ($u = Auth::user()) {
                Db::update('hr_users', ['locale' => $loc], ['id' => $u['id']]);
            }
        }
        $back = input('back', '/');
        redirect(str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : '/');
    }
}
