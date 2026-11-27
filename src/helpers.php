<?php
declare(strict_types=1);

use Meridian\Core\Auth;
use Meridian\Core\I18n;
use Meridian\Domain\Permissions;

function e(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function t(string $key, array $vars = []): string
{
    return I18n::t($key, $vars);
}

/** Aktuelle Zeit in UTC (DB-Format). */
function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/**
 * Unterordner, in dem Meridian HR liegt (z. B. "/hr"), sonst "". Ermittelt aus dem Pfad des Skripts:
 * /hr/public/index.php → /hr, /public/index.php → "", /index.php (Domain zeigt auf public/) → "".
 */
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $cfg = $GLOBALS['config']['base_path'] ?? null;
        if (is_string($cfg)) {
            $base = rtrim($cfg, '/');
        } else {
            $dir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
            $dir = preg_replace('#/public$#', '', rtrim($dir, '/'));
            $base = ($dir === '' || $dir === '.' || $dir === '/') ? '' : $dir;
        }
    }
    return $base;
}

/** Pfad der Anfrage ohne Unterordner und ohne „/public“ (für Routen und Menü). */
function request_path(): string
{
    $path = rawurldecode(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $base = base_path();
    if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
        $path = substr($path, strlen($base));
    }
    $path = preg_replace('#^/public(?=/|$)#', '', $path);
    $path = preg_replace('#^/index\.php(?=/|$)#', '', $path);
    return rtrim($path, '/') ?: '/';
}

/** Interner Link mit Unterordner. */
function url(string $path = '/'): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function redirect(string $to): never
{
    if (str_starts_with($to, '/') && !str_starts_with($to, '//')) {
        $to = base_path() . $to;
    }
    header('Location: ' . $to, true, 303);
    exit;
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function can(string $cap): bool
{
    $u = Auth::user();
    return $u !== null && Permissions::can($u['role'], $cap);
}

function require_cap(string $cap): void
{
    if (!can($cap)) {
        \Meridian\Core\View::error(403);
        exit;
    }
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

/** Datum oder null, wenn leer/ungültig (Y-m-d). */
function input_date(string $key): ?string
{
    $v = input($key);
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v ? $v : null;
}

/** UTC-Zeitstempel in lokale Zeit umrechnen und formatieren. */
function local_time(?string $utc, string $tz = 'Europe/Berlin', string $format = 'H:i'): string
{
    if (!$utc) {
        return '–';
    }
    $d = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $d->setTimezone(new DateTimeZone($tz))->format($format);
}

function fmt_date(?string $date): string
{
    if (!$date) {
        return '–';
    }
    $d = new DateTimeImmutable($date);
    return I18n::locale() === 'de' ? $d->format('d.m.Y') : $d->format('Y-m-d');
}

function fmt_minutes(int $minutes): string
{
    $sign = $minutes < 0 ? '−' : '';
    $minutes = abs($minutes);
    return sprintf('%s%d:%02d h', $sign, intdiv($minutes, 60), $minutes % 60);
}

function fmt_days(float $days): string
{
    $s = rtrim(rtrim(number_format($days, 1, I18n::locale() === 'de' ? ',' : '.', ''), '0'), ',.');
    return $s === '' ? '0' : $s;
}

function user_tz(): string
{
    $u = Auth::user();
    if ($u && $u['location_id']) {
        $tz = \Meridian\Core\Db::value('SELECT timezone FROM hr_locations WHERE id = ?', [$u['location_id']]);
        if ($tz) {
            return (string)$tz;
        }
    }
    return 'Europe/Berlin';
}

/** Absolute URL für Links in E-Mails (aus der Konfiguration, sonst aus der Anfrage). */
function absolute_url(string $path = '/'): string
{
    $base = rtrim((string)($GLOBALS['config']['base_url'] ?? ''), '/');
    if ($base === '' && isset($_SERVER['HTTP_HOST'])) {
        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $base = ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'];
    }
    // Unterordner ergänzen, falls die konfigurierte Adresse ihn nicht enthält
    if (base_path() !== '' && (parse_url($base, PHP_URL_PATH) ?? '') === '') {
        $base .= base_path();
    }
    return $base . '/' . ltrim($path, '/');
}
