<?php
declare(strict_types=1);

/**
 * Hintergrundarbeit, z. B. bei Strato als Cronjob stündlich:
 *   /usr/bin/php8.3 /pfad/zu/meridian-hr/bin/cron.php
 * Führt die Löschfristen aus und protokolliert das Ergebnis.
 */

use Meridian\Core\Audit;
use Meridian\Core\Db;
use Meridian\Domain\Retention;

if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/src/bootstrap.php';
meridian_boot();

foreach (Db::all('SELECT id, name FROM hr_companies') as $c) {
    $result = Retention::run((int)$c['id']);
    $total = array_sum($result);
    if ($total > 0) {
        Audit::log('retention.run', 'company', (int)$c['id'], $result, ['id' => null, 'company_id' => (int)$c['id']]);
    }
    printf("[%s] %s: %d Datensätze nach Löschfrist entfernt %s\n", gmdate('c'), $c['name'], $total, json_encode($result));
}
