<?php
declare(strict_types=1);

/**
 * Hintergrundarbeit per Kommandozeile (alternativ zur Cron-URL):
 *   php bin/cron.php
 * Löschfristen, Erinnerungen und Mailversand.
 */

use Meridian\Domain\Cron;

if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/src/bootstrap.php';
meridian_boot();
echo '[' . gmdate('c') . '] ' . json_encode(Cron::run(), JSON_UNESCAPED_UNICODE) . "\n";
