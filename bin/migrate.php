<?php
declare(strict_types=1);

/** Datenbank auf den neuesten Stand bringen (nach einem Update):  php bin/migrate.php */

use Meridian\Core\Db;

if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/src/bootstrap.php';
meridian_boot();
$ran = Db::migrateAll(MERIDIAN_ROOT . '/database/migrations');
echo $ran ? 'Ausgeführt: ' . implode(', ', $ran) . "\n" : "Datenbank ist aktuell.\n";
