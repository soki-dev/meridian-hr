<?php
declare(strict_types=1);

/**
 * Cronjob als Skript (z. B. Strato-Cronjob „PHP-Skript ausführen“): diese Datei stündlich starten.
 * Über den Browser ist sie gesperrt; dafür gibt es die geheime Cron-URL (Verwaltung → System).
 */

if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cgi-fcgi' && PHP_SAPI !== 'cgi') {
    http_response_code(403);
    exit;
}
if (PHP_SAPI !== 'cli' && isset($_SERVER['REQUEST_METHOD'])) {
    http_response_code(403); // Webaufruf über CGI ebenfalls ablehnen
    exit;
}
require __DIR__ . '/src/bootstrap.php';
meridian_boot();
echo '[' . gmdate('c') . '] ' . json_encode(\Meridian\Domain\Cron::run(), JSON_UNESCAPED_UNICODE) . "\n";
