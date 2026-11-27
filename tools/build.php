<?php
declare(strict_types=1);

/**
 * Baut das Upload-Paket für Strato:
 *   php tools/build.php
 * Ergebnis in dist/:
 *   meridian-hr-<VERSION>.zip   Programmdateien inkl. manifest.json (für saubere Updates)
 *   install.php                 Installations- und Update-Assistent
 * Beide Dateien in den Hauptordner der Domain hochladen und install.php im Browser öffnen.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__);
$version = trim((string)file_get_contents($root . '/VERSION'));
if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
    fwrite(STDERR, "VERSION ungültig: $version\n");
    exit(1);
}

$include = ['.htaccess', 'VERSION', 'CHANGELOG.md', 'README.md', 'INSTALL.md', 'APP.md', 'cron.php', 'bin', 'config/.htaccess', 'config/config.example.php',
    'database', 'docs', 'lang', 'public', 'src', 'templates', 'storage/.htaccess', 'storage/.gitkeep'];
$excludePattern = '#(^|/)(\.DS_Store|Thumbs\.db)$|\.sqlite$|^storage/(uploads|backups)/#';

$files = [];
foreach ($include as $item) {
    $path = $root . '/' . $item;
    if (is_file($path)) {
        $files[] = $item;
    } elseif (is_dir($path)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile()) {
                $files[] = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
            }
        }
    } else {
        fwrite(STDERR, "Fehlt: $item\n");
        exit(1);
    }
}
$files = array_values(array_filter(array_unique($files), fn($f) => !preg_match($excludePattern, $f)));
sort($files);

// Syntaxprüfung aller PHP-Dateien vor dem Packen
foreach ($files as $f) {
    if (str_ends_with($f, '.php')) {
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($root . '/' . $f) . ' 2>&1', $out, $code);
        if ($code !== 0) {
            fwrite(STDERR, "Syntaxfehler in $f\n" . implode("\n", $out) . "\n");
            exit(1);
        }
    }
}

// Quelle je Datei im Paket (normalerweise derselbe Pfad im Repository)
$sources = array_combine($files, array_map(fn($f) => $root . '/' . $f, $files));

// Android-App: fertige APK (android/ → ./gradlew assembleRelease) mit ausliefern, damit Mitarbeitende
// sie direkt vom eigenen Server laden können (…/app/meridian-hr.apk)
$apk = $root . '/android/app/build/outputs/apk/release/app-release.apk';
if (is_file($apk)) {
    $sources['public/app/meridian-hr.apk'] = $apk;
    @mkdir($root . '/dist', 0755, true);
    copy($apk, $root . '/dist/meridian-hr.apk');
}

$manifest = ['name' => 'meridian-hr', 'version' => $version, 'built_at' => gmdate('c'), 'files' => []];
foreach ($sources as $f => $src) {
    $manifest['files'][$f] = hash_file('sha256', $src);
}

@mkdir($root . '/dist', 0755, true);
foreach (glob($root . '/dist/meridian-hr-*.zip') ?: [] as $old) {
    unlink($old);
}
$zipPath = $root . "/dist/meridian-hr-$version.zip";
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "ZIP konnte nicht erstellt werden\n");
    exit(1);
}
foreach ($sources as $f => $src) {
    $zip->addFile($src, $f);
}
$zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$zip->close();

$installer = str_replace("'__VERSION__'", var_export($version, true), (string)file_get_contents($root . '/installer/install.php'));
file_put_contents($root . '/dist/install.php', $installer);
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($root . '/dist/install.php') . ' 2>&1', $o2, $c2);
if ($c2 !== 0) {
    fwrite(STDERR, "Syntaxfehler im Installer\n");
    exit(1);
}

printf("Paket:     dist/%s (%d Dateien, %s KB)\nInstaller: dist/install.php\nVersion:   %s\n",
    basename($zipPath), count($files) + 1, number_format(filesize($zipPath) / 1024, 0, ',', '.'), $version);
