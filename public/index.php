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

$r->get('/admin', [C\AdminController::class, 'index']);
$r->post('/admin/settings', [C\AdminController::class, 'settings']);
$r->post('/admin/locations', [C\AdminController::class, 'location']);
$r->post('/admin/departments', [C\AdminController::class, 'department']);
$r->post('/admin/users', [C\AdminController::class, 'saveUser']);
$r->get('/admin/audit', [C\AdminController::class, 'audit']);

$r->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
