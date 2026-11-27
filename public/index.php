<?php
declare(strict_types=1);

use Meridian\Controller as C;
use Meridian\Core\Auth;
use Meridian\Core\I18n;
use Meridian\Core\Router;

// PHP-Entwicklungsserver: statische Dateien direkt ausliefern
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

// Wartungsmodus während eines Updates
if (is_file(dirname(__DIR__) . '/storage/maintenance.flag')) {
    http_response_code(503);
    header('Retry-After: 120');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Wartung</title>'
        . '<div style="font-family:system-ui,sans-serif;max-width:480px;margin:15vh auto;padding:24px;text-align:center">'
        . '<h1>Kurze Wartung</h1><p>Meridian HR wird gerade aktualisiert. Bitte in ein paar Minuten neu laden.</p></div>';
    exit;
}
// Noch nicht installiert: zum Installer
if (!is_file(dirname(__DIR__) . '/config/config.php') && is_file(dirname(__DIR__) . '/install.php')) {
    $installBase = preg_replace('#/public$#', '', rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/'));
    header('Location: ' . ($installBase === '.' ? '' : $installBase) . '/install.php', true, 302);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$isApi = str_starts_with(request_path() . '/', '/api/v1/');
if (!$isApi) {
    session_name('meridian');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; style-src-attr 'unsafe-inline'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: geolocation=(self), camera=(), microphone=()');

try {
    $config = meridian_boot();
} catch (Throwable $e) {
    http_response_code(503);
    echo '<!doctype html><meta charset="utf-8"><title>Meridian HR</title><p style="font-family:sans-serif;padding:2rem">'
        . htmlspecialchars($e->getMessage()) . '</p>';
    exit;
}
$GLOBALS['config'] = $config;

// Schnittstelle für die Android-App: eigenes JSON-Format, Token statt Session
if ($isApi) {
    I18n::setLocale($config['default_locale'] ?? 'de');
    \Meridian\Api\Api::serve(request_path());
    exit;
}
I18n::setLocale($_SESSION['locale'] ?? Auth::user()['locale'] ?? $config['default_locale'] ?? 'de');

$r = new Router();
$r->get('/login', [C\AuthController::class, 'form'], true);
$r->get('/cron', [C\CronController::class, 'run'], true);
$r->post('/login', [C\AuthController::class, 'login'], true);
$r->post('/logout', [C\AuthController::class, 'logout']);
$r->post('/locale', [C\AuthController::class, 'locale'], true);
$r->get('/login/2fa', [C\AuthController::class, 'twoFactorForm'], true);
$r->post('/login/2fa', [C\AuthController::class, 'twoFactor'], true);
$r->get('/password/forgot', [C\AccountController::class, 'forgotForm'], true);
$r->post('/password/forgot', [C\AccountController::class, 'forgot'], true);
$r->get('/password/reset', [C\AccountController::class, 'resetForm'], true);
$r->post('/password/reset', [C\AccountController::class, 'reset'], true);
$r->get('/account', [C\AccountController::class, 'index']);
$r->post('/account/preferences', [C\AccountController::class, 'preferences']);
$r->post('/account/password', [C\AccountController::class, 'password']);
$r->post('/account/2fa', [C\AccountController::class, 'enable2fa']);
$r->post('/account/2fa/disable', [C\AccountController::class, 'disable2fa']);
$r->post('/account/2fa/recovery', [C\AccountController::class, 'newRecovery']);

$r->get('/', [C\DashboardController::class, 'index']);

$r->get('/globe', [C\GlobeController::class, 'index']);
$r->get('/api/globe', [C\GlobeController::class, 'data']);

$r->get('/time', [C\TimeController::class, 'index']);
$r->post('/time/in', [C\TimeController::class, 'clockIn']);
$r->post('/time/out', [C\TimeController::class, 'clockOut']);
$r->post('/time/break', [C\TimeController::class, 'toggleBreak']);
$r->post('/time/task', [C\TimeController::class, 'setTask']);
$r->post('/time/correction', [C\TimeController::class, 'requestCorrection']);
$r->get('/time/export', [C\TimeController::class, 'export']);

$r->get('/absences', [C\AbsenceController::class, 'index']);
$r->post('/absences', [C\AbsenceController::class, 'store']);
$r->post('/absences/{id}/cancel', [C\AbsenceController::class, 'cancel']);
$r->get('/absences/calendar', [C\AbsenceController::class, 'calendar']);

$r->get('/tasks', [C\TaskController::class, 'index']);
$r->post('/tasks', [C\TaskController::class, 'store']);
$r->post('/tasks/{id}/status', [C\TaskController::class, 'status']);

$r->get('/employees', [C\EmployeeController::class, 'index']);
$r->get('/employees/new', [C\EmployeeController::class, 'create']);
$r->post('/employees', [C\EmployeeController::class, 'store']);
$r->get('/employees/{id}', [C\EmployeeController::class, 'show']);
$r->get('/employees/{id}/edit', [C\EmployeeController::class, 'edit']);
$r->post('/employees/{id}', [C\EmployeeController::class, 'update']);

$r->get('/inbox', [C\InboxController::class, 'index']);
$r->post('/inbox/absence/{id}', [C\InboxController::class, 'absence']);
$r->post('/inbox/correction/{id}', [C\InboxController::class, 'correction']);

$r->get('/privacy', [C\PrivacyController::class, 'index']);
$r->post('/privacy/consent', [C\PrivacyController::class, 'consent']);
$r->get('/privacy/export', [C\PrivacyController::class, 'export']);

$r->get('/news', [C\NewsController::class, 'index']);
$r->post('/news', [C\NewsController::class, 'store']);

// Phase 2: Recruiting & Karriereseite
$r->get('/karriere', [C\CareerController::class, 'index'], true);
$r->get('/karriere/initiativ', [C\CareerController::class, 'show'], true);
$r->post('/karriere/initiativ', [C\CareerController::class, 'apply'], true);
$r->get('/karriere/{id}', [C\CareerController::class, 'show'], true);
$r->post('/karriere/{id}', [C\CareerController::class, 'apply'], true);
$r->get('/bewerbung/status', [C\CareerController::class, 'status'], true);
$r->post('/bewerbung/status', [C\CareerController::class, 'withdraw'], true);
$r->get('/recruiting', [C\RecruitingController::class, 'index']);
$r->get('/recruiting/pool', [C\RecruitingController::class, 'pool']);
$r->post('/recruiting/applications', [C\RecruitingController::class, 'manual']);
$r->get('/recruiting/jobs/new', [C\RecruitingController::class, 'newJob']);
$r->post('/recruiting/jobs', [C\RecruitingController::class, 'saveJob']);
$r->get('/recruiting/jobs/{id}', [C\RecruitingController::class, 'showJob']);
$r->get('/recruiting/jobs/{id}/edit', [C\RecruitingController::class, 'editJob']);
$r->post('/recruiting/jobs/{id}', [C\RecruitingController::class, 'saveJob']);
$r->post('/recruiting/jobs/{id}/action', [C\RecruitingController::class, 'jobAction']);
$r->get('/recruiting/applications/{id}', [C\RecruitingController::class, 'showApplication']);
$r->post('/recruiting/applications/{id}/stage', [C\RecruitingController::class, 'stage']);
$r->post('/recruiting/applications/{id}/rate', [C\RecruitingController::class, 'rate']);
$r->post('/recruiting/applications/{id}/note', [C\RecruitingController::class, 'note']);
$r->post('/recruiting/applications/{id}/interview', [C\RecruitingController::class, 'interview']);
$r->post('/recruiting/applications/{id}/hire', [C\RecruitingController::class, 'hire']);
$r->post('/recruiting/applications/{id}/delete', [C\RecruitingController::class, 'destroy']);
$r->get('/recruiting/interviews/{id}/ics', [C\RecruitingController::class, 'ics']);

// On-/Offboarding
$r->get('/onboarding', [C\OnboardingController::class, 'index']);
$r->post('/onboarding', [C\OnboardingController::class, 'start']);
$r->get('/onboarding/templates', [C\OnboardingController::class, 'templates']);
$r->post('/onboarding/templates', [C\OnboardingController::class, 'saveTemplate']);
$r->post('/onboarding/items/{id}/delete', [C\OnboardingController::class, 'deleteItem']);
$r->get('/onboarding/{id}', [C\OnboardingController::class, 'show']);
$r->post('/onboarding/{id}/cancel', [C\OnboardingController::class, 'cancel']);
$r->post('/onboarding/{id}/tasks', [C\OnboardingController::class, 'addTask']);
$r->post('/onboarding/tasks/{id}/toggle', [C\OnboardingController::class, 'toggle']);

// Dokumente, Vorlagen, Richtlinien
$r->get('/documents', [C\DocumentController::class, 'inbox']);
$r->get('/documents/templates', [C\DocumentController::class, 'templates']);
$r->post('/documents/templates', [C\DocumentController::class, 'saveTemplate']);
$r->post('/employees/{id}/files', [C\DocumentController::class, 'upload']);
$r->get('/employees/{id}/generate', [C\DocumentController::class, 'generate']);
$r->post('/employees/{id}/generate', [C\DocumentController::class, 'generate']);
$r->post('/employees/{id}/qualifications', [C\EmployeeController::class, 'addQualification']);
$r->post('/qualifications/{id}/delete', [C\EmployeeController::class, 'deleteQualification']);
$r->get('/files/{id}', [C\DocumentController::class, 'download']);
$r->post('/files/{id}/delete', [C\DocumentController::class, 'delete']);
$r->get('/policies', [C\PolicyController::class, 'index']);
$r->post('/policies', [C\PolicyController::class, 'store']);
$r->get('/policies/{id}', [C\PolicyController::class, 'show']);
$r->post('/policies/{id}/ack', [C\PolicyController::class, 'ack']);

// Dienstreisen
$r->get('/trips', [C\TripController::class, 'index']);
$r->post('/trips', [C\TripController::class, 'store']);
$r->get('/trips/overview', [C\TripController::class, 'overview']);
$r->post('/trips/{id}/cancel', [C\TripController::class, 'cancel']);
$r->post('/inbox/trip/{id}', [C\InboxController::class, 'trip']);
$r->post('/inbox/job/{id}', [C\InboxController::class, 'job']);

// Auswertungen, Organigramm, Equipment
$r->get('/reports', [C\ReportController::class, 'index']);
$r->get('/reports/export', [C\ReportController::class, 'export']);
$r->get('/org', [C\OrgController::class, 'index']);
$r->get('/assets', [C\AssetController::class, 'index']);
$r->post('/assets', [C\AssetController::class, 'store']);
$r->post('/assets/{id}/move', [C\AssetController::class, 'move']);

// Spesen
$r->get('/expenses', [C\ExpenseController::class, 'index']);
$r->post('/expenses', [C\ExpenseController::class, 'create']);
$r->get('/expenses/export', [C\ExpenseController::class, 'export']);
$r->get('/expenses/rates', [C\ExpenseController::class, 'rates']);
$r->post('/expenses/rates', [C\ExpenseController::class, 'rates']);
$r->post('/expenses/items/{id}/delete', [C\ExpenseController::class, 'deleteItem']);
$r->get('/expenses/{id}', [C\ExpenseController::class, 'show']);
$r->post('/expenses/{id}/items', [C\ExpenseController::class, 'addItem']);
$r->post('/expenses/{id}/days', [C\ExpenseController::class, 'saveDays']);
$r->post('/expenses/{id}/submit', [C\ExpenseController::class, 'submit']);
$r->post('/expenses/{id}/paid', [C\ExpenseController::class, 'paid']);
$r->post('/inbox/expense/{id}', [C\ExpenseController::class, 'decide']);

// Performance & Feedback
$r->get('/performance', [C\PerformanceController::class, 'index']);
$r->get('/goals', [C\PerformanceController::class, 'goals']);
$r->post('/goals', [C\PerformanceController::class, 'saveGoal']);
$r->post('/goals/{id}', [C\PerformanceController::class, 'saveGoal']);
$r->post('/reviews', [C\PerformanceController::class, 'createReview']);
$r->get('/reviews/templates', [C\PerformanceController::class, 'templates']);
$r->post('/reviews/templates', [C\PerformanceController::class, 'templates']);
$r->get('/reviews/{id}', [C\PerformanceController::class, 'review']);
$r->post('/reviews/{id}/answers', [C\PerformanceController::class, 'answers']);
$r->post('/reviews/{id}/complete', [C\PerformanceController::class, 'completeReview']);
$r->post('/reviews/{id}/ack', [C\PerformanceController::class, 'acknowledge']);
$r->get('/one-on-ones', [C\PerformanceController::class, 'oneOnOnes']);
$r->post('/one-on-ones', [C\PerformanceController::class, 'saveOneOnOne']);
$r->get('/kudos', [C\PerformanceController::class, 'kudos']);
$r->post('/kudos', [C\PerformanceController::class, 'sendKudos']);
$r->post('/kudos/{id}/react', [C\PerformanceController::class, 'react']);

$r->get('/admin', [C\AdminController::class, 'index']);
$r->post('/admin/settings', [C\AdminController::class, 'settings']);
$r->post('/admin/locations', [C\AdminController::class, 'location']);
$r->post('/admin/departments', [C\AdminController::class, 'department']);
$r->post('/admin/users', [C\AdminController::class, 'saveUser']);
$r->get('/admin/audit', [C\AdminController::class, 'audit']);
$r->post('/admin/test-mail', [C\AdminController::class, 'testMail']);
$r->post('/admin/backup', [C\AdminController::class, 'backup']);
$r->post('/admin/app', [C\AppController::class, 'save']);
$r->post('/admin/app/test', [C\AppController::class, 'test']);
$r->post('/admin/app/remove', [C\AppController::class, 'remove']);
$r->post('/devices/{id}/revoke', [C\AppController::class, 'revoke']);
$r->get('/admin/backup', [C\AdminController::class, 'downloadBackup']);

// Sitzung nach Inaktivität beenden; 2FA-Pflicht durchsetzen
if ($me = Auth::user()) {
    $idle = max(5, (int)\Meridian\Core\Settings::get((int)$me['company_id'], 'security.session_minutes')) * 60;
    if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > $idle) {
        Auth::logout();
        flash(t('login.timeout'), 'warn');
        redirect('/login');
    }
    $_SESSION['last_seen'] = time();
    $reqPath = request_path();
    if (!(int)$me['totp_enabled'] && \Meridian\Domain\Accounts::twoFactorRequired((int)$me['company_id'], $me['role'])
        && !str_starts_with($reqPath, '/account') && !in_array($reqPath, ['/logout', '/locale'], true)) {
        flash(t('2fa.required_notice'), 'warn');
        redirect('/account#twofa');
    }
}

// Abgeschaltete Module: Seiten nicht erreichbar
$path = request_path();
$moduleCompany = (int)(Auth::user()['company_id'] ?? 0) ?: (int)($config['public_company_id'] ?? 0) ?: (int)\Meridian\Core\Db::value('SELECT MIN(id) FROM hr_companies');
if ($moduleCompany && \Meridian\Domain\Modules::blocks($moduleCompany, $path)) {
    \Meridian\Core\View::error(404);
    exit;
}

$r->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
