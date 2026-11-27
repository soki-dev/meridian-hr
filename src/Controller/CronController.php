<?php
declare(strict_types=1);

namespace Meridian\Controller;

use Meridian\Domain\Cron;

/** Geheime Cron-URL für den Strato-Cronjob: https://deine-domain.de/cron?token=… (stündlich). */
final class CronController
{
    public function run(): void
    {
        $expected = (string)($GLOBALS['config']['cron_token'] ?? '');
        $token = (string)($_GET['token'] ?? '');
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        if (strlen($expected) < 32 || !hash_equals($expected, $token)) {
            http_response_code(403);
            echo "forbidden\n";
            return;
        }
        @set_time_limit(120);
        ignore_user_abort(true);
        $result = Cron::run();
        echo 'OK ' . gmdate('c') . "\n" . json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
    }
}
