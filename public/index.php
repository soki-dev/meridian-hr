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

require dirname(__DIR__) . '/src/bootstrap.php';

$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
session_name('meridian');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();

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
I18n::setLocale($_SESSION['locale'] ?? Auth::user()['locale'] ?? $config['default_locale'] ?? 'de');

$r = new Router();
$r->get('/login', [C\AuthController::class, 'form'], true);
$r->post('/login', [C\AuthController::class, 'login'], true);
$r->post('/logout', [C\AuthController::class, 'logout']);
$r->post('/locale', [C\AuthController::class, 'locale'], true);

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

$r->get('/admin', [C\AdminController::class, 'index']);
$r->post('/admin/settings', [C\AdminController::class, 'settings']);
$r->post('/admin/locations', [C\AdminController::class, 'location']);
$r->post('/admin/departments', [C\AdminController::class, 'department']);
$r->post('/admin/users', [C\AdminController::class, 'saveUser']);
$r->get('/admin/audit', [C\AdminController::class, 'audit']);

$r->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
