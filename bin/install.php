<?php
declare(strict_types=1);

/**
 * Einrichtung: schreibt config/config.php, legt die Tabellen an und lädt optional die Demo-Firma.
 *
 *   php bin/install.php --sqlite [--demo]                     (lokal, Datei unter storage/)
 *   php bin/install.php --host=... --db=... --user=... --pass=... [--demo]   (MariaDB, z. B. Strato)
 *   php bin/install.php --demo --force                        (Datenbank neu aufsetzen; löscht SQLite-Datei)
 */

use Meridian\Core\Crypto;
use Meridian\Core\Db;
use Meridian\Domain\DemoSeeder;

if (PHP_SAPI !== 'cli') {
    exit("Nur über die Kommandozeile.\n");
}
require dirname(__DIR__) . '/src/bootstrap.php';

$opts = getopt('', ['sqlite', 'demo', 'force', 'host:', 'port:', 'db:', 'user:', 'pass:', 'admin-email:', 'admin-password:']);
$configFile = MERIDIAN_ROOT . '/config/config.php';

if (is_file($configFile)) {
    $config = require $configFile;
    echo "Vorhandene Konfiguration wird verwendet.\n";
} else {
    $db = isset($opts['sqlite'])
        ? ['driver' => 'sqlite', 'path' => MERIDIAN_ROOT . '/storage/meridian.sqlite']
        : ['driver' => 'mysql', 'host' => $opts['host'] ?? 'localhost', 'port' => (int)($opts['port'] ?? 3306),
           'name' => $opts['db'] ?? 'meridian', 'user' => $opts['user'] ?? 'root', 'pass' => $opts['pass'] ?? ''];
    $config = [
        'app_name' => 'Meridian HR',
        'app_key' => Crypto::generateKey(),
        'default_locale' => 'de',
        'db' => $db,
    ];
    $php = "<?php\n// Von bin/install.php erzeugt. Den app_key sicher aufbewahren: ohne ihn sind verschlüsselte Felder verloren.\nreturn "
        . var_export($config, true) . ";\n";
    file_put_contents($configFile, $php);
    chmod($configFile, 0600);
    echo "config/config.php geschrieben.\n";
}

if (isset($opts['force']) && $config['db']['driver'] === 'sqlite' && is_file($config['db']['path'])) {
    unlink($config['db']['path']);
    echo "Alte SQLite-Datenbank gelöscht.\n";
}

meridian_boot($config);

$exists = false;
try {
    Db::value('SELECT COUNT(*) FROM hr_companies');
    $exists = true;
} catch (Throwable) {
}
if ($exists) {
    echo "Tabellen existieren bereits – Schema wird nicht erneut angelegt.\n";
} else {
    Db::migrate(MERIDIAN_ROOT . '/database/schema.sql');
    echo "Tabellen angelegt.\n";
}

if (isset($opts['demo'])) {
    if ((int)Db::value('SELECT COUNT(*) FROM hr_companies') > 0) {
        echo "Es gibt bereits eine Firma – Demo-Daten werden nicht geladen (mit --force neu aufsetzen).\n";
    } else {
        DemoSeeder::run();
        echo "\nDemo-Firma „Nordwind Logistik GmbH“ geladen. Anmeldung mit Passwort „" . DemoSeeder::PASSWORD . "“:\n";
        foreach (DemoSeeder::ACCOUNTS as $email => [, $label]) {
            printf("  %-20s %s\n", $email, $label);
        }
    }
} elseif ((int)Db::value('SELECT COUNT(*) FROM hr_companies') === 0) {
    $email = $opts['admin-email'] ?? null;
    $pass = $opts['admin-password'] ?? null;
    if (!$email || !$pass || strlen($pass) < 10) {
        echo "Hinweis: Für eine leere Firma --admin-email=… und --admin-password=… (mind. 10 Zeichen) angeben oder --demo verwenden.\n";
    } else {
        $cid = Db::insert('hr_companies', ['name' => 'Meine Firma', 'created_at' => now()]);
        foreach ([['vacation', 'Urlaub', 'Vacation', 1, 0, 1, '#22a06b'], ['sick', 'Krankheit', 'Sick leave', 0, 1, 0, '#d64545'],
                  ['flex', 'Gleittag', 'Flex day', 0, 0, 1, '#2f80ed'], ['special', 'Sonderurlaub', 'Special leave', 0, 0, 1, '#8e6bd6'],
                  ['training', 'Fortbildung', 'Training', 0, 0, 1, '#c9a227']] as [$code, $de, $en, $vac, $sens, $appr, $color]) {
            Db::insert('hr_absence_types', ['company_id' => $cid, 'code' => $code, 'name_de' => $de, 'name_en' => $en,
                'counts_vacation' => $vac, 'sensitive' => $sens, 'needs_approval' => $appr, 'color' => $color]);
        }
        Db::insert('hr_users', ['company_id' => $cid, 'email' => mb_strtolower($email), 'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
            'role' => 'hr_lead', 'locale' => 'de', 'active' => 1, 'created_at' => now()]);
        echo "Firma und Zugang ($email, Rolle HR-Leitung) angelegt.\n";
    }
}
echo "Fertig.\n";
