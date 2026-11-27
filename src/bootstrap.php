<?php
declare(strict_types=1);

use Meridian\Core\Crypto;
use Meridian\Core\Db;
use Meridian\Core\I18n;

define('MERIDIAN_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Meridian\\')) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 9)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require __DIR__ . '/helpers.php';

/** Konfiguration laden und Dienste initialisieren. Gibt die Konfiguration zurück. */
function meridian_boot(?array $config = null): array
{
    if ($config === null) {
        $file = MERIDIAN_ROOT . '/config/config.php';
        if (!is_file($file)) {
            throw new RuntimeException('config/config.php fehlt – bitte zuerst "php bin/install.php" ausführen.');
        }
        $config = require $file;
    }
    date_default_timezone_set('UTC');
    Db::connect($config['db']);
    Crypto::setKey($config['app_key']);
    I18n::setLocale($config['default_locale'] ?? 'de');
    \Meridian\Core\Mailer::configure($config['mail'] ?? []);
    $GLOBALS['config'] = $config;
    return $config;
}
