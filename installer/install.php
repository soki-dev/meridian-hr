<?php
declare(strict_types=1);

/*
 * Meridian HR – Installations- und Update-Assistent
 * ------------------------------------------------
 * 1. Diese Datei und meridian-hr-<version>.zip in den Hauptordner deiner (Sub-)Domain hochladen.
 * 2. https://deine-domain.de/install.php im Browser öffnen und den Schritten folgen.
 * Neuinstallation: Systemprüfung → Entpacken → Datenbank → Firma → Zugang → Module → Datenschutz → E-Mail → Installieren.
 * Update: Anmeldung als HR-Leitung/IT-Admin → Sicherung → neue Dateien → Datenbank-Migrationen.
 * Danach sperrt und löscht sich der Assistent selbst.
 */

const MI_VERSION = '__VERSION__';
const MI_MIN_PHP = '8.1.0';

$MI_ROOT = __DIR__;
error_reporting(E_ALL);
ini_set('display_errors', '0');
@set_time_limit(300);

session_name('mhr_install');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict',
    'secure' => ($_SERVER['HTTPS'] ?? '') === 'on']);
session_start();
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$_SESSION['mi'] ??= [];
$S = &$_SESSION['mi'];
$S['csrf'] ??= bin2hex(random_bytes(16));

// ---------- Hilfsfunktionen (Präfix mi_, damit nichts mit der App kollidiert) ----------

function mi_h(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mi_in(string $k, string $d = ''): string
{
    $v = $_POST[$k] ?? $d;
    return is_string($v) ? trim($v) : $d;
}

function mi_go(string $step): never
{
    header('Location: install.php?step=' . rawurlencode($step), true, 303);
    exit;
}

function mi_csrf(): string
{
    return '<input type="hidden" name="_csrf" value="' . mi_h($_SESSION['mi']['csrf']) . '">';
}

function mi_zip(string $root): ?array
{
    $best = null;
    foreach (glob($root . '/meridian-hr-*.zip') ?: [] as $f) {
        if (preg_match('/meridian-hr-(\d+\.\d+\.\d+)\.zip$/', $f, $m) && (!$best || version_compare($m[1], $best['version'], '>'))) {
            $best = ['path' => $f, 'version' => $m[1]];
        }
    }
    return $best;
}

function mi_installed_version(string $root): ?string
{
    return is_file($root . '/VERSION') ? trim((string)file_get_contents($root . '/VERSION')) : null;
}

function mi_base_url(): string
{
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($dir === '.' ? '' : $dir);
}

function mi_is_local(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

/** Systemprüfung: [Name, ok, Hinweis, Pflicht] */
function mi_checks(string $root): array
{
    $zip = mi_zip($root);
    $w = is_writable($root);
    return [
        ['PHP ' . PHP_VERSION, version_compare(PHP_VERSION, MI_MIN_PHP, '>='), 'Mindestens PHP 8.1 nötig, empfohlen 8.2 oder neuer. Bei Strato: Kundenmenü → Hosting → PHP-Version.', true],
        ['PDO MySQL (pdo_mysql)', extension_loaded('pdo_mysql'), 'Für die Strato-Datenbank (MariaDB).', true],
        ['Sodium (Verschlüsselung)', function_exists('sodium_crypto_secretbox'), 'Verschlüsselt IBAN, Gehalt usw. Ab PHP 7.2 normalerweise vorhanden.', true],
        ['mbstring', extension_loaded('mbstring'), 'Für Umlaute und Texte.', true],
        ['fileinfo', extension_loaded('fileinfo'), 'Prüft hochgeladene Dateien.', true],
        ['OpenSSL', extension_loaded('openssl'), 'Für verschlüsselten Mailversand (SMTP).', true],
        ['ZIP-Unterstützung', class_exists('ZipArchive'), 'Zum Entpacken des Pakets.', true],
        ['Schreibrechte im Ordner', $w, 'Der Ordner, in dem install.php liegt, muss beschreibbar sein.', true],
        ['Paket gefunden' . ($zip ? ': ' . basename($zip['path']) : ''), $zip !== null || is_file($root . '/src/bootstrap.php'), 'Bitte meridian-hr-x.y.z.zip in denselben Ordner wie install.php hochladen.', true],
        ['HTTPS', ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https', 'Empfohlen: SSL-Zertifikat aktivieren (bei Strato kostenlos), damit Passwörter verschlüsselt übertragen werden.', false],
        ['Ordner: ' . (in_array(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), ['/', '\\', '.'], true) ? 'Hauptverzeichnis' : dirname($_SERVER['SCRIPT_NAME'])), true, '', false],
        ['zlib (komprimierte Sicherungen)', function_exists('gzopen'), 'Optional – sonst werden Sicherungen unkomprimiert gespeichert.', false],
    ];
}

/** Paket entpacken. $skip: Pfade/Präfixe, die nicht überschrieben werden. Gibt Liste der Dateien zurück. */
/** OPcache (bei Strato aktiv) soll nach dem Entpacken sofort den neuen Code verwenden. */
function mi_opcache_forget(?string $file = null): void
{
    if (!function_exists('opcache_invalidate')) {
        return;
    }
    if ($file === null) {
        function_exists('opcache_reset') && @opcache_reset();
    } elseif (str_ends_with($file, '.php')) {
        @opcache_invalidate($file, true);
    }
}

function mi_extract(string $zipPath, string $root, array $skip): array
{
    $z = new ZipArchive();
    if ($z->open($zipPath) !== true) {
        throw new RuntimeException('Das ZIP-Paket lässt sich nicht öffnen.');
    }
    $files = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = (string)$z->getNameIndex($i);
        if ($name === '' || str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\')) {
            continue; // nie außerhalb des Ordners schreiben
        }
        foreach ($skip as $s) {
            if ($name === $s || str_starts_with($name, $s)) {
                continue 2;
            }
        }
        $target = $root . '/' . $name;
        if (str_ends_with($name, '/')) {
            is_dir($target) || mkdir($target, 0755, true);
            continue;
        }
        is_dir(dirname($target)) || mkdir(dirname($target), 0755, true);
        $data = $z->getFromIndex($i);
        if ($data === false || file_put_contents($target, $data) === false) {
            throw new RuntimeException('Konnte nicht schreiben: ' . $name);
        }
        mi_opcache_forget($target);
        $files[] = $name;
    }
    $z->close();
    mi_opcache_forget();
    return $files;
}

function mi_pdo(array $db): PDO
{
    if (($db['driver'] ?? 'mysql') === 'sqlite') {
        $pdo = new PDO('sqlite:' . $db['path']);
    } else {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], (int)$db['port'], $db['name']), $db['user'], $db['pass'],
            [PDO::ATTR_TIMEOUT => 8]);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $pdo;
}

function mi_has_tables(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT 1 FROM hr_companies LIMIT 1');
        return true;
    } catch (Throwable) {
        return false;
    }
}

/** Minimaler TOTP-Check für den Update-Login (gleiches Verfahren wie die App). */
function mi_totp_ok(string $secretB32, string $code): bool
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secretB32))) as $c) {
        $bits .= str_pad(decbin(strpos($alphabet, $c)), 5, '0', STR_PAD_LEFT);
    }
    $key = '';
    foreach (str_split($bits, 8) as $b) {
        if (strlen($b) === 8) {
            $key .= chr(bindec($b));
        }
    }
    $code = preg_replace('/\D/', '', $code);
    foreach ([0, -1, 1] as $w) {
        $h = hash_hmac('sha1', pack('N2', 0, intdiv(time(), 30) + $w), $key, true);
        $o = ord($h[19]) & 0x0f;
        $v = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
        if (hash_equals(str_pad((string)($v % 1000000), 6, '0', STR_PAD_LEFT), $code)) {
            return true;
        }
    }
    return false;
}

function mi_decrypt(string $cipher, string $appKey): ?string
{
    if (!str_starts_with($cipher, 'v1:')) {
        return null;
    }
    $raw = base64_decode(substr($cipher, 3), true);
    $key = base64_decode($appKey, true);
    if ($raw === false || $key === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
        return null;
    }
    $p = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
    return $p === false ? null : $p;
}

/** Installer (und auf Wunsch das ZIP) nach Abschluss entfernen. */
function mi_self_destruct(string $root, bool $zip): void
{
    register_shutdown_function(static function () use ($root, $zip) {
        if ($zip) {
            foreach (glob($root . '/meridian-hr-*.zip') ?: [] as $f) {
                @unlink($f);
            }
        }
        @unlink($root . '/install.php');
    });
}

// ---------- Modus bestimmen ----------

$configFile = $MI_ROOT . '/config/config.php';
$zip = mi_zip($MI_ROOT);
$installed = is_file($configFile);
$mode = $installed ? 'update' : 'install';
$step = (string)($_GET['step'] ?? ($mode === 'install' ? 'check' : 'login'));
$errors = [];
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($S['csrf'], (string)($_POST['_csrf'] ?? ''))) {
    $errors[] = 'Sitzung abgelaufen – bitte das Formular erneut absenden.';
    $_POST = [];
}
$action = (string)($_POST['action'] ?? '');

// Nach dem Entpacken stehen die Klassen der App zur Verfügung
$appLoaded = false;
$loadApp = function () use ($MI_ROOT, &$appLoaded): void {
    if (!$appLoaded && is_file($MI_ROOT . '/src/bootstrap.php')) {
        require_once $MI_ROOT . '/src/bootstrap.php';
        $appLoaded = true;
    }
};

$steps = $mode === 'install'
    ? ['check' => 'System', 'db' => 'Datenbank', 'company' => 'Firma', 'admin' => 'Zugang', 'modules' => 'Module', 'privacy' => 'Datenschutz', 'mail' => 'E-Mail', 'summary' => 'Installieren']
    : ['login' => 'Anmelden', 'update' => 'Update', 'done' => 'Fertig'];

// ================= NEUINSTALLATION =================
if ($mode === 'install') {
    if ($step !== 'check' && $step !== 'done' && empty($S['extracted'])) {
        $step = 'check';
    }
    if ($action === 'extract') {
        $failed = array_filter(mi_checks($MI_ROOT), fn($c) => $c[3] && !$c[1]);
        if ($failed) {
            $errors[] = 'Bitte zuerst die rot markierten Punkte beheben.';
        } else {
            try {
                if ($zip) {
                    $files = mi_extract($zip['path'], $MI_ROOT, ['install.php', 'config/config.php']);
                    $S['extracted_files'] = count($files);
                }
                $S['extracted'] = true;
                mi_go('db');
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
    }

    if ($action === 'db') {
        $db = ['driver' => 'mysql', 'host' => mi_in('host', 'rdbms.strato.de'), 'port' => (int)mi_in('port', '3306'),
            'name' => mi_in('name'), 'user' => mi_in('user'), 'pass' => (string)($_POST['pass'] ?? '')];
        if (mi_in('driver') === 'sqlite' && mi_is_local()) {
            $db = ['driver' => 'sqlite', 'path' => $MI_ROOT . '/storage/meridian.sqlite'];
        }
        $S['db_form'] = array_diff_key($db, ['pass' => 1]);
        try {
            if ($db['driver'] === 'mysql' && ($db['name'] === '' || $db['user'] === '')) {
                throw new RuntimeException('Bitte Datenbankname und Benutzer angeben.');
            }
            $pdo = mi_pdo($db);
            if (mi_has_tables($pdo)) {
                throw new RuntimeException('In dieser Datenbank ist Meridian HR bereits installiert. Bitte eine leere Datenbank wählen – oder für ein Update die vorhandene config/config.php behalten.');
            }
            if ($db['driver'] === 'mysql') {
                $ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
                $S['db_version'] = $ver;
                $pdo->exec('CREATE TABLE mhr_install_probe (id INT) ENGINE=InnoDB');
                $pdo->exec('DROP TABLE mhr_install_probe');
            }
            $S['db'] = $db;
            mi_go('company');
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, '1045')) {
                $msg = 'Anmeldung an der Datenbank abgelehnt – Benutzer oder Passwort prüfen.';
            } elseif (str_contains($msg, '2002') || str_contains($msg, 'getaddrinfo')) {
                $msg = 'Datenbank-Server nicht erreichbar – Host und Port prüfen (Strato: rdbms.strato.de, Port 3306).';
            } elseif (str_contains($msg, '1044') || str_contains($msg, '1049')) {
                $msg = 'Datenbank nicht gefunden oder kein Zugriff – Datenbankname prüfen (bei Strato z. B. DB1234567).';
            }
            $errors[] = $msg;
        }
    }

    if ($action === 'company') {
        $S['company'] = [
            'type' => mi_in('type') === 'demo' ? 'demo' : 'own',
            'name' => mi_in('company_name'), 'app_name' => mi_in('app_name', 'Meridian HR') ?: 'Meridian HR',
            'locale' => mi_in('locale') === 'en' ? 'en' : 'de', 'base_url' => rtrim(mi_in('base_url', mi_base_url()), '/'),
            'departments' => array_values(array_filter(array_map('trim', preg_split('/\R/', mi_in('departments'))))),
            'locations' => [],
        ];
        foreach ((array)($_POST['loc'] ?? []) as $l) {
            $l = array_map(fn($v) => is_string($v) ? trim($v) : '', (array)$l);
            if (($l['name'] ?? '') === '' && ($l['city'] ?? '') === '') {
                continue;
            }
            $S['company']['locations'][] = [$l['name'] ?: $l['city'], $l['city'] ?: $l['name'], strtoupper($l['country'] ?: 'DE'), $l['region'] ?? '',
                (float)str_replace(',', '.', $l['lat'] ?? '0'), (float)str_replace(',', '.', $l['lng'] ?? '0'), $l['tz'] ?: 'Europe/Berlin'];
        }
        if ($S['company']['type'] === 'own') {
            if ($S['company']['name'] === '') {
                $errors[] = 'Bitte den Firmennamen angeben.';
            }
            if (!$S['company']['locations']) {
                $errors[] = 'Bitte mindestens einen Standort angeben.';
            }
            foreach ($S['company']['locations'] as $l) {
                if (!in_array($l[6], DateTimeZone::listIdentifiers(), true)) {
                    $errors[] = 'Unbekannte Zeitzone beim Standort „' . $l[0] . '“.';
                }
                if (abs($l[4]) < 0.0001 && abs($l[5]) < 0.0001) {
                    $errors[] = 'Für „' . $l[0] . '“ fehlen die Koordinaten (Stadt aus der Liste wählen oder Breite/Länge eintragen).';
                }
            }
        }
        if (!filter_var($S['company']['base_url'], FILTER_VALIDATE_URL)) {
            $errors[] = 'Die Adresse (URL) ist ungültig.';
        }
        if (!$errors) {
            mi_go('admin');
        }
    }

    if ($action === 'admin') {
        $pw = (string)($_POST['password'] ?? '');
        $S['admin'] = ['first_name' => mi_in('first_name'), 'last_name' => mi_in('last_name'), 'email' => mb_strtolower(mi_in('email')), 'job_title' => mi_in('job_title')];
        if ($S['admin']['first_name'] === '' || $S['admin']['last_name'] === '') {
            $errors[] = 'Bitte Vor- und Nachnamen angeben.';
        }
        if (!filter_var($S['admin']['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Bitte eine gültige E-Mail-Adresse angeben.';
        } elseif (str_ends_with($S['admin']['email'], '@demo.test')) {
            $errors[] = 'Bitte eine echte E-Mail-Adresse verwenden.';
        }
        if (mb_strlen($pw) < 12) {
            $errors[] = 'Das Passwort braucht mindestens 12 Zeichen (Administrationszugang).';
        } elseif ($pw !== (string)($_POST['password2'] ?? '')) {
            $errors[] = 'Die Passwörter stimmen nicht überein.';
        }
        if (!$errors) {
            $S['admin']['password'] = $pw;
            mi_go('modules');
        }
    }

    if ($action === 'modules') {
        $loadApp();
        $S['modules'] = [];
        foreach (array_keys(\Meridian\Domain\Modules::ALL) as $m) {
            $S['modules'][$m] = isset($_POST['m'][$m]) ? '1' : '0';
        }
        mi_go('privacy');
    }

    if ($action === 'privacy') {
        $num = fn(string $k, int $min, int $max, int $def) => (string)max($min, min($max, (int)mi_in($k, (string)$def)));
        $roles = array_values(array_intersect(['employee', 'lead', 'hr', 'hr_lead', 'management', 'works_council', 'dpo', 'admin'], (array)($_POST['twofa'] ?? [])));
        $S['privacy'] = [
            'globe.max_precision' => mi_in('precision') === 'city' ? 'city' : 'location',
            'globe.employees_see_names' => isset($_POST['names']) ? '1' : '0',
            'absence.two_step' => isset($_POST['two_step']) ? '1' : '0',
            'reports.min_group' => $num('min_group', 2, 50, 5),
            'security.2fa_roles' => implode(',', $roles),
            'security.session_minutes' => $num('session_minutes', 5, 1440, 120),
            'security.password_min' => $num('password_min', 8, 64, 10),
            'retention.applications_days' => $num('ret_applications', 30, 3650, 180),
            'retention.time_entries_days' => $num('ret_time', 365, 36500, 1095),
            'retention.audit_days' => $num('ret_audit', 365, 36500, 3650),
            'retention.access_days' => $num('ret_access', 90, 36500, 730),
            'retention.rejected_absences_days' => $num('ret_absences', 30, 3650, 365),
            'retention.login_attempts_days' => '1',
        ];
        mi_go('mail');
    }

    if ($action === 'mail' || $action === 'testmail') {
        $S['mail'] = ['enabled' => mi_in('enabled') === '1', 'host' => mi_in('host', 'smtp.strato.de'), 'port' => (int)mi_in('port', '465'),
            'encryption' => in_array(mi_in('encryption'), ['ssl', 'tls', 'none'], true) ? mi_in('encryption') : 'ssl',
            'user' => mi_in('user'), 'pass' => ($_POST['pass'] ?? '') !== '' ? (string)$_POST['pass'] : ($S['mail']['pass'] ?? ''),
            'from_email' => mi_in('from_email'), 'from_name' => mi_in('from_name', 'Meridian HR')];
        if ($S['mail']['enabled'] && !filter_var($S['mail']['from_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Bitte eine gültige Absenderadresse angeben.';
        }
        if (!$errors && $action === 'testmail') {
            $loadApp();
            try {
                \Meridian\Core\Mailer::test($S['mail'], mi_in('test_to') ?: ($S['admin']['email'] ?? ''));
                $notice = 'Testmail wurde verschickt – bitte im Postfach nachsehen (auch im Spam-Ordner).';
                $S['mail_tested'] = true;
            } catch (Throwable $e) {
                $errors[] = 'Testmail fehlgeschlagen: ' . $e->getMessage();
            }
            $step = 'mail';
        } elseif (!$errors) {
            mi_go('summary');
        }
    }

    if ($action === 'install') {
        if (empty($S['db']) || empty($S['company']) || (empty($S['admin']['password'])) || !isset($S['modules'], $S['privacy'], $S['mail'])) {
            $errors[] = 'Es fehlen noch Angaben aus vorherigen Schritten.';
        } else {
            $loadApp();
            try {
                @mkdir($MI_ROOT . '/storage', 0750, true);
                $config = [
                    'app_name' => $S['company']['app_name'],
                    'app_key' => \Meridian\Core\Crypto::generateKey(),
                    'default_locale' => $S['company']['locale'],
                    'base_url' => $S['company']['base_url'],
                    'cron_token' => bin2hex(random_bytes(24)),
                    'db' => $S['db'],
                    'mail' => $S['mail'],
                ];
                $php = "<?php\n// Erzeugt vom Installations-Assistenten am " . gmdate('Y-m-d H:i') . " UTC.\n"
                    . "// WICHTIG: app_key sicher aufbewahren – ohne ihn sind verschlüsselte Felder (IBAN, Gehalt …) nicht mehr lesbar.\nreturn "
                    . var_export($config, true) . ";\n";
                if (file_put_contents($configFile . '.tmp', $php) === false || !rename($configFile . '.tmp', $configFile)) {
                    throw new RuntimeException('config/config.php konnte nicht geschrieben werden (Schreibrechte?).');
                }
                @chmod($configFile, 0600);
                meridian_boot($config);
                \Meridian\Core\Db::migrateAll($MI_ROOT . '/database/migrations');
                $settings = $S['privacy'];
                foreach ($S['modules'] as $m => $on) {
                    $settings['module.' . $m] = $on;
                }
                $settings['recruiting.career_page'] = $S['modules']['career'] ?? '1';
                if ($S['company']['type'] === 'demo') {
                    $demo = \Meridian\Domain\DemoSeeder::run();
                    $cid = (int)$demo['company_id'];
                    foreach ($settings as $k => $v) {
                        \Meridian\Core\Settings::set($cid, $k, (string)$v);
                    }
                    $empId = $demo['employees']['hrlead'];
                    \Meridian\Core\Db::insert('hr_users', ['company_id' => $cid, 'employee_id' => null, 'email' => $S['admin']['email'],
                        'password_hash' => password_hash($S['admin']['password'], PASSWORD_DEFAULT), 'role' => 'hr_lead', 'locale' => $S['company']['locale'],
                        'active' => 1, 'password_changed_at' => gmdate('Y-m-d H:i:s'), 'created_at' => gmdate('Y-m-d H:i:s')]);
                } else {
                    \Meridian\Domain\Defaults::createCompany(['company' => $S['company']['name'], 'settings' => $settings, 'locations' => $S['company']['locations'],
                        'departments' => $S['company']['departments'], 'admin' => $S['admin'], 'locale' => $S['company']['locale']]);
                }
                file_put_contents($MI_ROOT . '/storage/install.lock', json_encode(['version' => mi_installed_version($MI_ROOT), 'installed_at' => gmdate('c')]));
                $S['done'] = ['url' => $config['base_url'], 'cron' => $config['cron_token'], 'email' => $S['admin']['email'], 'kind' => 'install',
                    'delete_zip' => isset($_POST['delete_zip'])];
                unset($S['admin']['password'], $S['db'], $S['mail']);
                mi_go('done');
            } catch (Throwable $e) {
                // Halbe Installation zurückrollen, damit ein erneuter Versuch möglich ist
                @unlink($configFile);
                $errors[] = 'Installation fehlgeschlagen: ' . $e->getMessage();
            }
        }
    }
}

// ================= UPDATE =================
if ($mode === 'update') {
    $config = require $configFile;
    if ($action === 'login') {
        try {
            $pdo = mi_pdo($config['db']);
            $u = $pdo->prepare("SELECT * FROM hr_users WHERE email = ? AND active = 1 AND role IN ('hr_lead','admin')");
            $u->execute([mb_strtolower(mi_in('email'))]);
            $user = $u->fetch(PDO::FETCH_ASSOC);
            $ok = $user && password_verify((string)($_POST['password'] ?? ''), $user['password_hash']);
            if ($ok && (int)($user['totp_enabled'] ?? 0) === 1) {
                $secret = mi_decrypt((string)$user['totp_secret'], $config['app_key']);
                $ok = $secret !== null && mi_totp_ok($secret, mi_in('code'));
            }
            usleep(400000); // bremst Rateversuche
            if ($ok) {
                session_regenerate_id(true);
                $S['update_user'] = ['id' => (int)$user['id'], 'email' => $user['email']];
                mi_go('update');
            }
            $errors[] = 'Anmeldung fehlgeschlagen. Nur HR-Leitung oder IT-Administration dürfen aktualisieren (bei aktiver Zwei-Faktor-Anmeldung den Code angeben).';
        } catch (Throwable $e) {
            $errors[] = 'Datenbank nicht erreichbar: ' . $e->getMessage();
        }
    }
    if ($step !== 'login' && $step !== 'done' && empty($S['update_user'])) {
        $step = 'login';
    }
    if ($action === 'update' && !empty($S['update_user'])) {
        if (!$zip) {
            $errors[] = 'Kein Update-Paket (meridian-hr-x.y.z.zip) gefunden.';
        } else {
            $flag = $MI_ROOT . '/storage/maintenance.flag';
            try {
                @mkdir($MI_ROOT . '/storage', 0750, true);
                file_put_contents($flag, gmdate('c'));
                $old = mi_installed_version($MI_ROOT) ?? '?';
                $oldManifest = is_file($MI_ROOT . '/manifest.json') ? (json_decode((string)file_get_contents($MI_ROOT . '/manifest.json'), true) ?: []) : [];
                // 1) Sicherung mit dem bisherigen Code (Datenbank ist noch unverändert)
                $backupName = null;
                if (isset($_POST['backup'])) {
                    $loadApp();
                    meridian_boot($config);
                    if (class_exists(\Meridian\Core\Backup::class)) {
                        $backupName = \Meridian\Core\Backup::create('vor-update-' . preg_replace('/[^\w.-]/', '', $old));
                    } else {
                        $backupName = '(ältere Version ohne Sicherungsfunktion – bitte bei Strato eine Datenbanksicherung anlegen)';
                    }
                }
                // 2) Neue Dateien – Konfiguration, Uploads und Sicherungen bleiben unberührt
                mi_extract($zip['path'], $MI_ROOT, ['install.php', 'config/config.php', 'storage/']);
                // 3) Dateien entfernen, die es in der neuen Version nicht mehr gibt (nur Programmordner)
                $newManifest = json_decode((string)@file_get_contents($MI_ROOT . '/manifest.json'), true) ?: [];
                $removed = 0;
                foreach (array_diff(array_keys($oldManifest['files'] ?? []), array_keys($newManifest['files'] ?? [])) as $f) {
                    if (preg_match('#^(src|templates|lang|public|database|bin|docs)/#', $f) && !str_contains($f, '..') && is_file($MI_ROOT . '/' . $f)) {
                        @unlink($MI_ROOT . '/' . $f);
                        $removed++;
                    }
                }
                // 4) Migrationen mit dem neuen Code in einem eigenen Prozess-Schritt
                $S['update_pending'] = ['from' => $old, 'backup' => $backupName, 'removed' => $removed, 'delete_zip' => isset($_POST['delete_zip'])];
                mi_go('migrate');
            } catch (Throwable $e) {
                @unlink($flag);
                $errors[] = 'Update fehlgeschlagen: ' . $e->getMessage() . ' – Die Sicherung liegt unter storage/backups/.';
            }
        }
    }
    if ($step === 'migrate' && !empty($S['update_user']) && !empty($S['update_pending'])) {
        // Frischer Request: lädt den neuen Code (OPcache vorsorglich leeren)
        mi_opcache_forget();
        try {
            $loadApp();
            meridian_boot($config);
            $ran = \Meridian\Core\Db::migrateAll($MI_ROOT . '/database/migrations');
            // Adresse in der Konfiguration an den tatsächlichen Ordner anpassen (Unterordner-Installationen)
            $detected = mi_base_url();
            if (($config['base_url'] ?? '') !== $detected && parse_url($detected, PHP_URL_HOST) === parse_url((string)($config['base_url'] ?? $detected), PHP_URL_HOST)) {
                $cfgText = (string)file_get_contents($configFile);
                $new = preg_replace("#'base_url' => '[^']*'#", "'base_url' => " . var_export($detected, true), $cfgText, 1, $count);
                if ($count === 1 && file_put_contents($configFile, $new) !== false) {
                    $config['base_url'] = $detected;
                }
            }
            foreach (\Meridian\Core\Db::all('SELECT id FROM hr_companies') as $c) {
                \Meridian\Domain\Defaults::install((int)$c['id']); // neue Standardinhalte ergänzen, Vorhandenes bleibt
            }
            \Meridian\Core\Backup::prune(10);
            file_put_contents($MI_ROOT . '/storage/install.lock', json_encode(['version' => mi_installed_version($MI_ROOT), 'updated_at' => gmdate('c')]));
            $S['done'] = ['kind' => 'update', 'from' => $S['update_pending']['from'], 'to' => mi_installed_version($MI_ROOT), 'migrations' => $ran,
                'backup' => $S['update_pending']['backup'], 'removed' => $S['update_pending']['removed'], 'url' => $config['base_url'] ?? mi_base_url(),
                'cron' => $config['cron_token'] ?? '', 'delete_zip' => $S['update_pending']['delete_zip']];
            unset($S['update_pending']);
            @unlink($MI_ROOT . '/storage/maintenance.flag');
            mi_go('done');
        } catch (Throwable $e) {
            $errors[] = 'Datenbank-Update fehlgeschlagen: ' . $e->getMessage() . ' – Die Seite bleibt im Wartungsmodus. Sicherung: storage/backups/' . ($S['update_pending']['backup'] ?? '–');
            $step = 'update';
        }
    }
}

// Abschluss: Installer sperren und löschen
if ($step === 'done' && !empty($S['done'])) {
    $done = $S['done'];
    mi_self_destruct($MI_ROOT, !empty($done['delete_zip']));
    $_SESSION = [];
} elseif ($step === 'done') {
    $step = $mode === 'install' ? 'check' : 'login';
}

// Für Formulare: Städte & Zeitzonen
$cities = [];
if ($mode === 'install' && !empty($S['extracted'])) {
    $loadApp();
    if (class_exists(\Meridian\Domain\Cities::class)) {
        foreach (\Meridian\Domain\Cities::LIST as [$n, $c, $lat, $lng]) {
            $cities[$n] = [$c, $lat, $lng];
        }
    }
}
$tzCountry = ['DE' => 'Europe/Berlin', 'AT' => 'Europe/Vienna', 'CH' => 'Europe/Zurich', 'NL' => 'Europe/Amsterdam', 'BE' => 'Europe/Brussels', 'FR' => 'Europe/Paris',
    'GB' => 'Europe/London', 'IE' => 'Europe/Dublin', 'ES' => 'Europe/Madrid', 'PT' => 'Europe/Lisbon', 'IT' => 'Europe/Rome', 'DK' => 'Europe/Copenhagen',
    'SE' => 'Europe/Stockholm', 'NO' => 'Europe/Oslo', 'FI' => 'Europe/Helsinki', 'PL' => 'Europe/Warsaw', 'CZ' => 'Europe/Prague', 'HU' => 'Europe/Budapest',
    'TR' => 'Europe/Istanbul', 'AE' => 'Asia/Dubai', 'US' => 'America/New_York', 'CA' => 'America/Toronto', 'MX' => 'America/Mexico_City', 'BR' => 'America/Sao_Paulo',
    'AR' => 'America/Argentina/Buenos_Aires', 'CO' => 'America/Bogota', 'NG' => 'Africa/Lagos', 'KE' => 'Africa/Nairobi', 'ZA' => 'Africa/Johannesburg',
    'IN' => 'Asia/Kolkata', 'SG' => 'Asia/Singapore', 'CN' => 'Asia/Shanghai', 'JP' => 'Asia/Tokyo', 'KR' => 'Asia/Seoul', 'AU' => 'Australia/Sydney'];
$cityTz = ['San Francisco' => 'America/Los_Angeles', 'Chicago' => 'America/Chicago'];
$regions = ['' => '–', 'BW' => 'Baden-Württemberg', 'BY' => 'Bayern', 'BE' => 'Berlin', 'BB' => 'Brandenburg', 'HB' => 'Bremen', 'HH' => 'Hamburg', 'HE' => 'Hessen',
    'MV' => 'Mecklenburg-Vorpommern', 'NI' => 'Niedersachsen', 'NW' => 'Nordrhein-Westfalen', 'RP' => 'Rheinland-Pfalz', 'SL' => 'Saarland', 'SN' => 'Sachsen',
    'ST' => 'Sachsen-Anhalt', 'SH' => 'Schleswig-Holstein', 'TH' => 'Thüringen'];
$moduleInfo = [
    'globe' => ['Live-Globus', 'Eingestempelte Mitarbeitende je Standort auf dem Globus.'],
    'time' => ['Stempeluhr', 'Arbeitszeiterfassung mit ArbZG-Prüfung und Korrekturen.'],
    'absences' => ['Urlaub & Abwesenheit', 'Anträge, Krankmeldungen, Team-Kalender, Feiertage.'],
    'tasks' => ['Aufgaben', 'Aufgaben, die auf dem Globus als „arbeitet an“ erscheinen.'],
    'news' => ['Neuigkeiten', 'Ankündigungen je Standort.'],
    'org' => ['Organigramm', 'Automatisch aus den Vorgesetzten.'],
    'recruiting' => ['Recruiting', 'Stellen, Bewerbungen, Interviews, Talentpool.'],
    'career' => ['Karriereseite', 'Öffentliche Stellenseite unter /karriere (braucht Recruiting).'],
    'onboarding' => ['On-/Offboarding', 'Checklisten für Ein- und Austritte.'],
    'documents' => ['Dokumente', 'Digitale Personalakte, Postfach, Vorlagen.'],
    'policies' => ['Richtlinien', 'Mit Lesebestätigung.'],
    'trips' => ['Dienstreisen', 'Anträge, Freigabe, Reisesicherheit.'],
    'expenses' => ['Spesen', 'Reisekosten und Verpflegungspauschalen (braucht Dienstreisen).'],
    'performance' => ['Performance & Feedback', 'Mitarbeitergespräche, Ziele, 1:1s, Kudos.'],
    'assets' => ['Equipment', 'Laptops, Handys, Schlüssel – wer hat was.'],
    'reports' => ['Auswertungen', 'Aggregierte Kennzahlen mit Mindestgruppengröße.'],
];
$f = fn(string $section, string $key, string $default = '') => mi_h($S[$section][$key] ?? $default);

// ================= AUSGABE =================
$headMode = ($step === 'done' && ($done['kind'] ?? '') === 'install') ? 'install' : $mode;
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $headMode === 'install' ? 'Installation' : 'Update' ?> · Meridian HR</title>
<style>
:root{--bg:#eef2f8;--panel:#fff;--text:#15203a;--muted:#5b6780;--line:#dde3ee;--accent:#2f6bff;--ok:#18865a;--bad:#c93a3a;--warn:#a05a00;color-scheme:light}
*{box-sizing:border-box}body{margin:0;font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;background:var(--bg);color:var(--text)}
.wrap{max-width:860px;margin:0 auto;padding:24px 16px 60px}header{display:flex;align-items:center;gap:12px;margin-bottom:18px}
header svg{width:36px;height:36px;color:var(--accent)}header h1{font-size:1.3rem;margin:0}header small{color:var(--muted)}
.steps{display:flex;gap:4px;flex-wrap:wrap;margin:0 0 18px;padding:0;list-style:none}.steps li{flex:1;min-width:84px;font-size:.78rem;padding:6px 8px;border-radius:8px;background:#e3e9f4;color:var(--muted);text-align:center}
.steps li.on{background:var(--accent);color:#fff;font-weight:600}.steps li.done{background:#d7eee3;color:var(--ok)}
.card{background:var(--panel);border:1px solid var(--line);border-radius:14px;padding:22px;box-shadow:0 8px 24px rgba(15,30,70,.06);margin-bottom:16px}
h2{font-size:1.1rem;margin:0 0 6px}p{margin:.4em 0}.muted{color:var(--muted)}small{font-size:.84em}
label{display:flex;flex-direction:column;gap:4px;font-size:.86rem;color:var(--muted);font-weight:500;margin:10px 0}
input,select,textarea{font:inherit;color:var(--text);background:#fff;border:1px solid #cfd8e8;border-radius:10px;padding:8px 10px;min-height:38px;width:100%}
textarea{min-height:90px}input[type=checkbox],input[type=radio]{width:auto;min-height:0;accent-color:var(--accent)}
label.check{flex-direction:row;align-items:flex-start;gap:8px;color:var(--text)}label.check span small{display:block;color:var(--muted)}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:0 14px}.row{display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap}.row>*{flex:1}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;font:inherit;font-weight:600;padding:10px 18px;border-radius:10px;border:1px solid #cfd8e8;background:#fff;color:var(--text);cursor:pointer;text-decoration:none}
.btn.primary{background:var(--accent);border-color:var(--accent);color:#fff}.btn:hover{filter:brightness(.97)}.actions{display:flex;justify-content:space-between;gap:10px;margin-top:18px;flex-wrap:wrap}
.msg{padding:10px 14px;border-radius:10px;margin:0 0 14px;border:1px solid}.msg.err{background:#fdeeee;border-color:#f0c4c4;color:#8a2020}.msg.ok{background:#e8f6ef;border-color:#bfe3d0;color:#145c3d}.msg.warn{background:#fff4e2;border-color:#f0d8a8;color:#7a4a00}
table{width:100%;border-collapse:collapse}td{padding:7px 6px;border-bottom:1px solid var(--line);vertical-align:top}td.st{width:28px;font-weight:700}.ok{color:var(--ok)}.bad{color:var(--bad)}.opt{color:var(--warn)}
.loc{border:1px solid var(--line);border-radius:12px;padding:6px 12px;margin:8px 0}.loc .grid{grid-template-columns:repeat(auto-fill,minmax(150px,1fr))}
code,.mono{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:.86rem;background:#f2f5fa;border-radius:6px;padding:2px 6px;word-break:break-all}
.copy{display:block;padding:10px;margin:6px 0}dl{display:grid;grid-template-columns:max-content 1fr;gap:4px 16px;margin:8px 0}dt{color:var(--muted)}dd{margin:0}
details summary{cursor:pointer;color:var(--accent);font-weight:600;margin:8px 0}
</style>
</head>
<body>
<div class="wrap">
<header>
  <svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="13" fill="none" stroke="currentColor" stroke-width="2"/><ellipse cx="16" cy="16" rx="6" ry="13" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M3 16h26" stroke="currentColor" stroke-width="1.6"/><circle cx="21.5" cy="10.5" r="2.6" fill="#18a37a"/></svg>
  <div><h1>Meridian HR · <?= $headMode === 'install' ? 'Installation' : 'Update' ?></h1>
    <small>Assistent <?= mi_h(MI_VERSION) ?><?= $zip ? ' · Paket ' . mi_h($zip['version']) : '' ?><?= $headMode === 'update' ? ' · installiert: ' . mi_h(mi_installed_version($MI_ROOT) ?? '?') : '' ?></small></div>
</header>

<?php if ($step !== 'done'): ?>
<ol class="steps"><?php $seen = true; foreach ($steps as $k => $label): $cur = $k === $step || ($step === 'migrate' && $k === 'update'); if ($cur) { $seen = false; } ?>
  <li class="<?= $cur ? 'on' : ($seen ? 'done' : '') ?>"><?= mi_h($label) ?></li><?php endforeach; ?></ol>
<?php endif; ?>

<?php foreach ($errors as $e): ?><div class="msg err" role="alert"><?= mi_h($e) ?></div><?php endforeach; ?>
<?php if ($notice): ?><div class="msg ok" role="status"><?= mi_h($notice) ?></div><?php endif; ?>

<?php if ($mode === 'install' && $step === 'check'): $checks = mi_checks($MI_ROOT); $blocking = array_filter($checks, fn($c) => $c[3] && !$c[1]); ?>
<div class="card">
  <h2>Willkommen!</h2>
  <p>Dieser Assistent richtet Meridian HR auf deinem Webspace ein. Du brauchst die Zugangsdaten deiner Strato-Datenbank
     (Kundenmenü → Datenbanken und Webspace → Datenbankverwaltung) und – wenn Mails verschickt werden sollen – ein E-Mail-Postfach.</p>
  <table>
    <?php foreach ($checks as [$name, $ok, $hint, $required]): ?>
      <tr><td class="st <?= $ok ? 'ok' : ($required ? 'bad' : 'opt') ?>"><?= $ok ? '✓' : ($required ? '✕' : '!') ?></td>
        <td><strong><?= mi_h($name) ?></strong><?php if (!$ok): ?><br><small class="muted"><?= mi_h($hint) ?></small><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </table>
  <form method="post"><?= mi_csrf() ?><input type="hidden" name="action" value="extract">
    <div class="actions"><span class="muted"><?= $blocking ? 'Bitte die rot markierten Punkte beheben und die Seite neu laden.' : 'Alles bereit. Im nächsten Schritt wird das Paket entpackt.' ?></span>
      <button class="btn primary"<?= $blocking ? ' disabled' : '' ?>>Paket entpacken &amp; weiter →</button></div>
  </form>
</div>

<?php elseif ($mode === 'install' && $step === 'db'): $d = $S['db_form'] ?? []; ?>
<div class="card">
  <h2>Datenbank</h2>
  <p class="muted">Bei Strato findest du die Daten unter <em>Datenbanken und Webspace → Datenbankverwaltung</em>. Lege dort eine neue, leere Datenbank an.
     Das Passwort hast du beim Anlegen selbst vergeben.</p>
  <?php if (!empty($S['extracted_files'])): ?><div class="msg ok"><?= (int)$S['extracted_files'] ?> Dateien entpackt.</div><?php endif; ?>
  <form method="post"><?= mi_csrf() ?><input type="hidden" name="action" value="db">
    <div class="grid">
      <label>Server (Host)<input name="host" value="<?= mi_h($d['host'] ?? 'rdbms.strato.de') ?>" required></label>
      <label>Port<input name="port" value="<?= mi_h($d['port'] ?? '3306') ?>" inputmode="numeric"></label>
      <label>Datenbankname<input name="name" value="<?= mi_h($d['name'] ?? '') ?>" placeholder="DB1234567" required></label>
      <label>Benutzer<input name="user" value="<?= mi_h($d['user'] ?? '') ?>" placeholder="U1234567" required autocomplete="off"></label>
      <label>Passwort<input type="password" name="pass" autocomplete="new-password"></label>
    </div>
    <?php if (mi_is_local()): ?><details><summary>Lokaler Test</summary><label class="check"><input type="checkbox" name="driver" value="sqlite"> <span>SQLite statt MariaDB (nur lokal)</span></label></details><?php endif; ?>
    <div class="actions"><a class="btn" href="install.php?step=check">← Zurück</a><button class="btn primary">Verbindung prüfen &amp; weiter →</button></div>
  </form>
</div>

<?php elseif ($mode === 'install' && $step === 'company'): $c = $S['company'] ?? []; $locs = $c['locations'] ?? [['', '', 'DE', '', '', '', 'Europe/Berlin']]; ?>
<div class="card">
  <h2>Firma</h2>
  <?php if (!empty($S['db_version'])): ?><div class="msg ok">Datenbank verbunden (<?= mi_h($S['db_version']) ?>).</div><?php endif; ?>
  <form method="post"><?= mi_csrf() ?><input type="hidden" name="action" value="company">
    <label class="check"><input type="radio" name="type" value="own"<?= ($c['type'] ?? 'own') === 'own' ? ' checked' : '' ?> data-type> <span><strong>Eigene Firma einrichten</strong><small>Echte Standorte und Abteilungen – für den produktiven Einsatz.</small></span></label>
    <label class="check"><input type="radio" name="type" value="demo"<?= ($c['type'] ?? '') === 'demo' ? ' checked' : '' ?> data-type> <span><strong>Demo-Firma zum Ausprobieren</strong><small>„Nordwind Logistik“ mit 50 erfundenen Personen und Beispieldaten. Dein Zugang (nächster Schritt) wird als HR-Leitung angelegt.</small></span></label>
    <div class="grid">
      <label data-own>Firmenname<input name="company_name" value="<?= $f('company', 'name') ?>" placeholder="Muster GmbH"></label>
      <label>Name der Anwendung<input name="app_name" value="<?= $f('company', 'app_name', 'Meridian HR') ?>"></label>
      <label>Standardsprache<select name="locale"><option value="de">Deutsch</option><option value="en"<?= ($c['locale'] ?? '') === 'en' ? ' selected' : '' ?>>English</option></select></label>
      <label>Adresse (URL)<input name="base_url" value="<?= mi_h($c['base_url'] ?? mi_base_url()) ?>"></label>
    </div>
    <div data-own>
      <label>Abteilungen (eine pro Zeile)<textarea name="departments" rows="5"><?= mi_h(implode("\n", $c['departments'] ?? ['Geschäftsführung', 'Personal', 'Vertrieb', 'IT', 'Finanzen'])) ?></textarea></label>
      <h2 style="margin-top:14px">Standorte</h2>
      <p class="muted">Stadt aus der Liste wählen – Land, Zeitzone und Koordinaten für den Globus werden dann ergänzt. Das Bundesland bestimmt die Feiertage.</p>
      <div id="locs">
        <?php foreach ($locs as $i => $l): ?>
          <div class="loc"><div class="grid">
            <label>Name<input name="loc[<?= $i ?>][name]" value="<?= mi_h($l[0]) ?>" placeholder="Zentrale Berlin"></label>
            <label>Stadt<input name="loc[<?= $i ?>][city]" value="<?= mi_h($l[1]) ?>" list="cities" data-city></label>
            <label>Land (ISO)<input name="loc[<?= $i ?>][country]" value="<?= mi_h($l[2] ?: 'DE') ?>" maxlength="2" data-country></label>
            <label>Bundesland<select name="loc[<?= $i ?>][region]"><?php foreach ($regions as $rk => $rv): ?><option value="<?= $rk ?>"<?= ($l[3] ?? '') === $rk ? ' selected' : '' ?>><?= mi_h($rv) ?></option><?php endforeach; ?></select></label>
            <label>Zeitzone<input name="loc[<?= $i ?>][tz]" value="<?= mi_h($l[6] ?: 'Europe/Berlin') ?>" list="tzs" data-tz></label>
            <label>Breite / Länge<span class="row"><input name="loc[<?= $i ?>][lat]" value="<?= mi_h($l[4]) ?>" data-lat aria-label="Breite"><input name="loc[<?= $i ?>][lng]" value="<?= mi_h($l[5]) ?>" data-lng aria-label="Länge"></span></label>
          </div></div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn" id="addloc">+ Weiterer Standort</button>
    </div>
    <datalist id="cities"><?php foreach (array_keys($cities) as $cn): ?><option value="<?= mi_h($cn) ?>"><?php endforeach; ?></datalist>
    <datalist id="tzs"><?php foreach (DateTimeZone::listIdentifiers() as $tz): ?><option value="<?= mi_h($tz) ?>"><?php endforeach; ?></datalist>
    <div class="actions"><a class="btn" href="install.php?step=db">← Zurück</a><button class="btn primary">Weiter →</button></div>
  </form>
</div>
<script>
(function () {
  var cities = <?= json_encode($cities, JSON_UNESCAPED_UNICODE) ?>, tzc = <?= json_encode($tzCountry) ?>, tzcity = <?= json_encode($cityTz) ?>;
  function bind(box) {
    var city = box.querySelector('[data-city]');
    city.addEventListener('change', function () {
      var c = cities[city.value]; if (!c) return;
      box.querySelector('[data-country]').value = c[0];
      box.querySelector('[data-lat]').value = c[1]; box.querySelector('[data-lng]').value = c[2];
      box.querySelector('[data-tz]').value = tzcity[city.value] || tzc[c[0]] || 'Europe/Berlin';
      var name = box.querySelector('input[name$="[name]"]'); if (!name.value) name.value = 'Standort ' + city.value;
    });
  }
  document.querySelectorAll('.loc').forEach(bind);
  document.getElementById('addloc').addEventListener('click', function () {
    var boxes = document.querySelectorAll('.loc'), last = boxes[boxes.length - 1], n = boxes.length;
    var clone = last.cloneNode(true);
    clone.querySelectorAll('input,select').forEach(function (el) {
      el.name = el.name.replace(/loc\[\d+\]/, 'loc[' + n + ']');
      if (el.tagName === 'INPUT') el.value = el.hasAttribute('data-country') ? 'DE' : (el.hasAttribute('data-tz') ? 'Europe/Berlin' : '');
    });
    last.parentNode.appendChild(clone); bind(clone);
  });
  function sync() {
    var own = document.querySelector('[data-type][value=own]').checked;
    document.querySelectorAll('[data-own]').forEach(function (el) { el.style.display = own ? '' : 'none'; });
  }
  document.querySelectorAll('[data-type]').forEach(function (r) { r.addEventListener('change', sync); }); sync();
})();
</script>

<?php elseif ($mode === 'install' && $step === 'admin'): ?>
<div class="card">
  <h2>Dein Zugang (HR-Leitung)</h2>
  <p class="muted">Mit diesem Zugang verwaltest du alles Weitere: Personal, Rechte, Einstellungen. Weitere Personen lädst du später per E-Mail ein.</p>
  <form method="post"><?= mi_csrf() ?><input type="hidden" name="action" value="admin">
    <div class="grid">
      <label>Vorname<input name="first_name" value="<?= $f('admin', 'first_name') ?>" required autocomplete="given-name"></label>
      <label>Nachname<input name="last_name" value="<?= $f('admin', 'last_name') ?>" required autocomplete="family-name"></label>
      <label>E-Mail (Login)<input type="email" name="email" value="<?= $f('admin', 'email') ?>" required autocomplete="username"></label>
      <label>Position<input name="job_title" value="<?= $f('admin', 'job_title', 'HR-Leitung') ?>"></label>
      <label>Passwort (mind. 12 Zeichen)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
      <label>Passwort wiederholen<input type="password" name="password2" required minlength="12" autocomplete="new-password"></label>
    </div>
    <div class="actions"><a class="btn" href="install.php?step=company">← Zurück</a><button class="btn primary">Weiter →</button></div>
  </form>
</div>

<?php elseif ($mode === 'install' && $step === 'modules'): ?>
<div class="card">
  <h2>Module</h2>
  <p class="muted">Was soll Meridian HR können? Alles lässt sich später unter <em>Verwaltung</em> ändern. Grundfunktionen (Personalakte, Rechte, Datenschutz, Verwaltung) sind immer aktiv.</p>
  <form method="post"><?= mi_csrf() ?><input type="hidden" name="action" value="modules">
    <div class="grid">
      <?php foreach ($moduleInfo as $m => [$label, $desc]): ?>
        <label class="check"><input type="checkbox" name="m[<?= $m ?>]" value="1"<?= ($S['modules'][$m] ?? '1') === '1' ? ' checked' : '' ?>> <span><strong><?= mi_h($label) ?></strong><small><?= mi_h($desc) ?></small></span></label>
      <?php endforeach; ?>
    </div>
    <div class="actions"><a class="btn" href="install.php?step=admin">← Zurück</a><button class="btn primary">Weiter →</button></div>
  </form>
</div>

<?php elseif ($mode === 'install' && $step === 'privacy'): $p = $S['privacy'] ?? []; $twofa = isset($p['security.2fa_roles']) ? explode(',', $p['security.2fa_roles']) : ['hr', 'hr_lead', 'admin']; ?>
<div class="card">
  <h2>Datenschutz, Sicherheit &amp; Löschfristen</h2>
  <p class="muted">Voreingestellt ist die datensparsamste Variante. Änderungen an der Ortung sind mitbestimmungspflichtig – am besten mit Betriebsrat und Datenschutz abstimmen.</p>
  <form method="post"><?= mi_csrf() ?><input type="hidden" name="action" value="privacy">
    <h2 style="margin-top:12px">Globus</h2>
    <label class="check"><input type="radio" name="precision" value="location"<?= ($p['globe.max_precision'] ?? 'location') === 'location' ? ' checked' : '' ?>> <span><strong>Nur Standort</strong> (empfohlen)<small>Angezeigt wird der Standort, den man beim Einstempeln wählt. Keine Ortung.</small></span></label>
    <label class="check"><input type="radio" name="precision" value="city"<?= ($p['globe.max_precision'] ?? '') === 'city' ? ' checked' : '' ?>> <span><strong>Stadt mit Einwilligung</strong><small>Bei Kundenterminen/Reisen darf man freiwillig die ungefähre Stadt teilen.</small></span></label>
    <label class="check"><input type="checkbox" name="names"<?= ($p['globe.employees_see_names'] ?? '0') === '1' ? ' checked' : '' ?>> <span>Mitarbeitende sehen Namen von Kolleg:innen auf dem Globus<small>Sonst nur Zahlen je Standort. Teamleitung und HR sehen Namen immer.</small></span></label>
    <label class="check"><input type="checkbox" name="two_step"<?= ($p['absence.two_step'] ?? '0') === '1' ? ' checked' : '' ?>> <span>Urlaub zweistufig freigeben (Teamleitung → HR)</span></label>
    <h2 style="margin-top:16px">Sicherheit</h2>
    <p class="muted">Zwei-Faktor-Anmeldung (Authenticator-App) verpflichtend für:</p>
    <div class="grid">
      <?php foreach (['employee' => 'Mitarbeitende', 'lead' => 'Teamleitung', 'hr' => 'Personal (HR)', 'hr_lead' => 'HR-Leitung', 'management' => 'Geschäftsführung', 'works_council' => 'Betriebsrat', 'dpo' => 'Datenschutz', 'admin' => 'IT-Administration'] as $rk => $rl): ?>
        <label class="check"><input type="checkbox" name="twofa[]" value="<?= $rk ?>"<?= in_array($rk, $twofa, true) ? ' checked' : '' ?>> <span><?= mi_h($rl) ?></span></label>
      <?php endforeach; ?>
    </div>
    <div class="grid">
      <label>Automatisch abmelden nach (Minuten)<input type="number" name="session_minutes" min="5" max="1440" value="<?= mi_h($p['security.session_minutes'] ?? '120') ?>"></label>
      <label>Mindestlänge Passwörter<input type="number" name="password_min" min="8" max="64" value="<?= mi_h($p['security.password_min'] ?? '10') ?>"></label>
      <label>Mindestgruppengröße Auswertungen<input type="number" name="min_group" min="2" max="50" value="<?= mi_h($p['reports.min_group'] ?? '5') ?>"></label>
    </div>
    <h2 style="margin-top:16px">Löschfristen (Tage)</h2>
    <div class="grid">
      <label>Abgeschlossene Bewerbungen<input type="number" name="ret_applications" value="<?= mi_h($p['retention.applications_days'] ?? '180') ?>"></label>
      <label>Zeitbuchungen<input type="number" name="ret_time" value="<?= mi_h($p['retention.time_entries_days'] ?? '1095') ?>"></label>
      <label>Abgelehnte Anträge<input type="number" name="ret_absences" value="<?= mi_h($p['retention.rejected_absences_days'] ?? '365') ?>"></label>
      <label>Zugriffsprotokoll<input type="number" name="ret_access" value="<?= mi_h($p['retention.access_days'] ?? '730') ?>"></label>
      <label>Änderungsprotokoll<input type="number" name="ret_audit" value="<?= mi_h($p['retention.audit_days'] ?? '3650') ?>"></label>
    </div>
    <p class="muted"><small>Aufbewahrungspflichten (z. B. steuer- und sozialversicherungsrelevante Unterlagen) bitte mit Steuerberatung/Datenschutz abstimmen – keine Rechtsberatung.</small></p>
    <div class="actions"><a class="btn" href="install.php?step=modules">← Zurück</a><button class="btn primary">Weiter →</button></div>
  </form>
</div>

<?php elseif ($mode === 'install' && $step === 'mail'): $m = $S['mail'] ?? []; ?>
<div class="card">
  <h2>E-Mail-Versand</h2>
  <p class="muted">Für Einladungen, „Passwort vergessen“, Freigaben und Erinnerungen. Bei Strato: ein Postfach anlegen (z. B. <code>hr@deine-firma.de</code>)
     und hier dessen Zugangsdaten eintragen. Server <code>smtp.strato.de</code>, Port 465 (SSL) oder 587 (STARTTLS).</p>
  <form method="post"><?= mi_csrf() ?><input type="hidden" name="action" value="mail">
    <label class="check"><input type="radio" name="enabled" value="1"<?= !empty($m['enabled']) || !isset($m['enabled']) ? ' checked' : '' ?>> <span><strong>E-Mails verschicken</strong> (empfohlen)</span></label>
    <label class="check"><input type="radio" name="enabled" value="0"<?= isset($m['enabled']) && !$m['enabled'] ? ' checked' : '' ?>> <span><strong>Vorerst ohne E-Mail</strong><small>Einladungslinks werden dann angezeigt und müssen selbst weitergegeben werden. Später in config/config.php nachtragbar.</small></span></label>
    <div class="grid">
      <label>SMTP-Server<input name="host" value="<?= $f('mail', 'host', 'smtp.strato.de') ?>"></label>
      <label>Port<input name="port" value="<?= $f('mail', 'port', '465') ?>" inputmode="numeric"></label>
      <label>Verschlüsselung<select name="encryption"><?php foreach (['ssl' => 'SSL (Port 465)', 'tls' => 'STARTTLS (Port 587)', 'none' => 'keine (nicht empfohlen)'] as $ek => $ev): ?><option value="<?= $ek ?>"<?= ($m['encryption'] ?? 'ssl') === $ek ? ' selected' : '' ?>><?= $ev ?></option><?php endforeach; ?></select></label>
      <label>Benutzer (meist die E-Mail-Adresse)<input name="user" value="<?= $f('mail', 'user') ?>" autocomplete="off"></label>
      <label>Passwort<input type="password" name="pass" placeholder="<?= !empty($m['pass']) ? '(gespeichert – leer lassen)' : '' ?>" autocomplete="new-password"></label>
      <label>Absender-Adresse<input type="email" name="from_email" value="<?= $f('mail', 'from_email') ?>" placeholder="hr@deine-firma.de"></label>
      <label>Absender-Name<input name="from_name" value="<?= $f('mail', 'from_name', 'Meridian HR') ?>"></label>
      <label>Testmail an<input type="email" name="test_to" value="<?= mi_h($S['admin']['email'] ?? '') ?>"></label>
    </div>
    <div class="actions"><a class="btn" href="install.php?step=privacy">← Zurück</a>
      <span><button class="btn" name="action" value="testmail">Testmail senden</button> <button class="btn primary">Weiter →</button></span></div>
  </form>
</div>

<?php elseif ($mode === 'install' && $step === 'summary'): $c = $S['company'] ?? []; ?>
<div class="card">
  <h2>Zusammenfassung</h2>
  <dl>
    <dt>Datenbank</dt><dd><?= mi_h(($S['db']['driver'] ?? '') === 'sqlite' ? 'SQLite (lokal)' : (($S['db']['user'] ?? '') . '@' . ($S['db']['host'] ?? '') . ' / ' . ($S['db']['name'] ?? ''))) ?></dd>
    <dt>Firma</dt><dd><?= mi_h(($c['type'] ?? '') === 'demo' ? 'Demo-Firma „Nordwind Logistik“' : ($c['name'] ?? '')) ?></dd>
    <?php if (($c['type'] ?? '') !== 'demo'): ?>
      <dt>Standorte</dt><dd><?= mi_h(implode(', ', array_map(fn($l) => $l[0], $c['locations'] ?? []))) ?></dd>
      <dt>Abteilungen</dt><dd><?= mi_h(implode(', ', $c['departments'] ?? [])) ?></dd>
    <?php endif; ?>
    <dt>Adresse</dt><dd><?= mi_h($c['base_url'] ?? '') ?></dd>
    <dt>Zugang</dt><dd><?= mi_h(($S['admin']['first_name'] ?? '') . ' ' . ($S['admin']['last_name'] ?? '') . ' · ' . ($S['admin']['email'] ?? '')) ?> (HR-Leitung)</dd>
    <dt>Module</dt><dd><?= mi_h(implode(', ', array_map(fn($k) => $moduleInfo[$k][0], array_keys(array_filter($S['modules'] ?? [], fn($v) => $v === '1'))))) ?></dd>
    <dt>Globus</dt><dd><?= ($S['privacy']['globe.max_precision'] ?? '') === 'city' ? 'Stadt mit Einwilligung' : 'Nur Standort' ?></dd>
    <dt>2FA-Pflicht</dt><dd><?= mi_h($S['privacy']['security.2fa_roles'] ?? '' ?: 'keine') ?></dd>
    <dt>E-Mail</dt><dd><?= !empty($S['mail']['enabled']) ? mi_h(($S['mail']['from_email'] ?? '') . ' über ' . ($S['mail']['host'] ?? '')) . (!empty($S['mail_tested']) ? ' ✓ getestet' : ' (nicht getestet)') : 'aus' ?></dd>
  </dl>
  <form method="post"><?= mi_csrf() ?><input type="hidden" name="action" value="install">
    <label class="check"><input type="checkbox" name="delete_zip" value="1" checked> <span>Installationspaket (ZIP) danach ebenfalls löschen</span></label>
    <div class="actions"><a class="btn" href="install.php?step=mail">← Zurück</a><button class="btn primary">Jetzt installieren</button></div>
  </form>
</div>

<?php elseif ($mode === 'update' && $step === 'login'): $iv = mi_installed_version($MI_ROOT); ?>
<div class="card">
  <h2>Update anmelden</h2>
  <?php if (!$zip): ?><div class="msg warn">Kein Update-Paket gefunden. Bitte <code>meridian-hr-x.y.z.zip</code> neben diese Datei hochladen.</div>
  <?php elseif ($iv && version_compare($zip['version'], $iv, '<')): ?><div class="msg warn">Das Paket (<?= mi_h($zip['version']) ?>) ist älter als die installierte Version (<?= mi_h($iv) ?>). Ein Downgrade wird nicht unterstützt.</div>
  <?php else: ?><p>Gefunden: <strong><?= mi_h($zip['version']) ?></strong> · installiert: <strong><?= mi_h($iv ?? 'unbekannt') ?></strong></p><?php endif; ?>
  <p class="muted">Aus Sicherheitsgründen ist eine Anmeldung als <strong>HR-Leitung</strong> oder <strong>IT-Administration</strong> nötig. Eine Neuinstallation ist gesperrt, solange <code>config/config.php</code> existiert.</p>
  <form method="post"><?= mi_csrf() ?><input type="hidden" name="action" value="login">
    <div class="grid">
      <label>E-Mail<input type="email" name="email" required autocomplete="username"></label>
      <label>Passwort<input type="password" name="password" required autocomplete="current-password"></label>
      <label>2FA-Code (falls aktiv)<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7"></label>
    </div>
    <div class="actions"><span></span><button class="btn primary"<?= !$zip || ($iv && version_compare($zip['version'], $iv, '<')) ? ' disabled' : '' ?>>Anmelden →</button></div>
  </form>
</div>

<?php elseif ($mode === 'update' && ($step === 'update' || $step === 'migrate')): $iv = mi_installed_version($MI_ROOT);
  $pending = [];
  if ($zip) {
      $zz = new ZipArchive();
      if ($zz->open($zip['path']) === true) {
          $have = [];
          try {
              $pdo = mi_pdo($config['db']);
              $have = $pdo->query('SELECT name FROM hr_schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
          } catch (Throwable) {
          }
          for ($i = 0; $i < $zz->numFiles; $i++) {
              if (preg_match('#^database/migrations/(\d+_[\w-]+)\.sql$#', (string)$zz->getNameIndex($i), $mm) && !in_array($mm[1], $have, true)) {
                  $pending[] = $mm[1];
              }
          }
          $changelog = (string)$zz->getFromName('CHANGELOG.md');
          $zz->close();
      }
  } ?>
<div class="card">
  <h2>Update auf <?= mi_h($zip['version'] ?? '?') ?></h2>
  <p>Angemeldet als <strong><?= mi_h($S['update_user']['email'] ?? '') ?></strong>. Installiert: <?= mi_h($iv ?? '?') ?>.</p>
  <dl>
    <dt>Datenbank-Änderungen</dt><dd><?= $pending ? mi_h(implode(', ', $pending)) : 'keine' ?></dd>
    <dt>Bleibt erhalten</dt><dd>config/config.php (inkl. Schlüssel), hochgeladene Dateien, Sicherungen</dd>
    <dt>Ablauf</dt><dd>Wartungsmodus an → Datensicherung → neue Dateien → Datenbank aktualisieren → Wartungsmodus aus</dd>
  </dl>
  <?php if (!empty($changelog)): ?><details><summary>Was ist neu?</summary><pre class="mono" style="white-space:pre-wrap"><?= mi_h(mb_substr($changelog, 0, 6000)) ?></pre></details><?php endif; ?>
  <form method="post" action="install.php?step=update"><?= mi_csrf() ?><input type="hidden" name="action" value="update">
    <label class="check"><input type="checkbox" name="backup" value="1" checked> <span>Vorher Datenbank sichern (empfohlen)<small>Wird unter storage/backups abgelegt und ist in der Verwaltung herunterladbar.</small></span></label>
    <label class="check"><input type="checkbox" name="delete_zip" value="1" checked> <span>Update-Paket danach löschen</span></label>
    <div class="actions"><span class="muted">Dauert meist unter einer Minute. Bitte das Fenster offen lassen.</span><button class="btn primary">Update starten</button></div>
  </form>
</div>

<?php elseif ($step === 'done'): ?>
<div class="card">
  <?php if (($done['kind'] ?? '') === 'install'): ?>
    <h2>🎉 Installation abgeschlossen</h2>
    <p>Meridian HR ist bereit. Melde dich mit <strong><?= mi_h($done['email']) ?></strong> an.</p>
  <?php else: ?>
    <h2>✓ Update abgeschlossen</h2>
    <p>Von <?= mi_h($done['from']) ?> auf <strong><?= mi_h($done['to']) ?></strong>.
      <?= $done['migrations'] ? 'Datenbank aktualisiert: ' . mi_h(implode(', ', $done['migrations'])) . '.' : 'Keine Datenbank-Änderungen nötig.' ?>
      <?= $done['removed'] ? (int)$done['removed'] . ' veraltete Dateien entfernt.' : '' ?></p>
    <?php if ($done['backup']): ?><p class="muted">Sicherung: <code><?= mi_h($done['backup']) ?></code> (Verwaltung → Sicherungen)</p><?php endif; ?>
  <?php endif; ?>
  <h2 style="margin-top:18px">Cronjob einrichten</h2>
  <p class="muted">Damit Löschfristen, Erinnerungen und Mails zuverlässig laufen, diese Adresse stündlich aufrufen lassen –
     z. B. im Strato-Kundenmenü unter <em>Cronjob-Verwaltung</em> (Typ „URL“ bzw. „Webseite aufrufen“) oder bei einem externen Cron-Dienst:</p>
  <code class="copy"><?= mi_h(rtrim($done['url'], '/') . '/cron?token=' . $done['cron']) ?></code>
  <p class="muted"><small>Die Adresse ist geheim (wie ein Passwort). Du findest sie jederzeit unter Verwaltung → System.</small></p>
  <div class="msg ok">Der Installations-Assistent hat sich gesperrt und wird jetzt gelöscht<?= !empty($done['delete_zip']) ? ' – das Paket ebenfalls' : '' ?>.
    Falls er noch im Ordner liegt (fehlende Rechte), bitte <code>install.php</code> per FTP löschen.</div>
  <div class="actions"><span></span><a class="btn primary" href="<?= mi_h(rtrim($done['url'], '/')) ?>/login">Zur Anmeldung →</a></div>
</div>
<?php endif; ?>
<p class="muted" style="text-align:center"><small>Meridian HR · Hilfe: INSTALL.md im Paket</small></p>
</div>
</body>
</html>
