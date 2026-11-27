<?php
declare(strict_types=1);

namespace Meridian\Core;

/**
 * Datensicherung ohne Shell-Zugriff (Strato): SQL-Dump aller hr_-Tabellen nach storage/backups/.
 * Der Ordner ist per .htaccess gesperrt; Download nur über die Verwaltung.
 * Hinweis: Hochgeladene Dateien (storage/uploads) und config/config.php (Schlüssel!) gehören
 * zusätzlich gesichert – das geht per FTP/SFTP.
 */
final class Backup
{
    public static function dir(): string
    {
        $d = MERIDIAN_ROOT . '/storage/backups';
        if (!is_dir($d)) {
            mkdir($d, 0750, true);
        }
        return $d;
    }

    /** Legt eine Sicherung an und gibt den Dateinamen zurück. */
    public static function create(string $reason = 'manual'): string
    {
        $stamp = gmdate('Y-m-d_His');
        if (Db::driver() === 'sqlite') {
            $name = "meridian-backup-$stamp-$reason.sqlite";
            $src = (string)(Db::all('PRAGMA database_list')[0]['file'] ?? '');
            if ($src === '' || !copy($src, self::dir() . '/' . $name)) {
                throw new \RuntimeException('SQLite-Sicherung fehlgeschlagen.');
            }
            return $name;
        }
        $gz = function_exists('gzopen');
        $name = "meridian-backup-$stamp-$reason.sql" . ($gz ? '.gz' : '');
        $path = self::dir() . '/' . $name;
        $fh = $gz ? gzopen($path, 'wb6') : fopen($path, 'wb');
        $w = $gz ? fn(string $s) => gzwrite($fh, $s) : fn(string $s) => fwrite($fh, $s);
        $pdo = Db::pdo();
        $w("-- Meridian HR Sicherung " . gmdate('c') . " (" . $reason . ")\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        $tables = array_column($pdo->query("SHOW TABLES LIKE 'hr\\_%'")->fetchAll(\PDO::FETCH_NUM), 0);
        foreach ($tables as $table) {
            $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(\PDO::FETCH_NUM)[1];
            $w("DROP TABLE IF EXISTS `$table`;\n$create;\n\n");
            $offset = 0;
            do {
                $rows = $pdo->query("SELECT * FROM `$table` LIMIT 500 OFFSET $offset")->fetchAll(\PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row));
                    $w("INSERT INTO `$table` (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', $vals) . ");\n");
                }
                $offset += 500;
            } while (count($rows) === 500);
            $w("\n");
        }
        $w("SET FOREIGN_KEY_CHECKS=1;\n");
        $gz ? gzclose($fh) : fclose($fh);
        return $name;
    }

    /** @return array<int,array{name:string,size:int,time:int}> neueste zuerst */
    public static function list(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/meridian-backup-*') ?: [] as $f) {
            $out[] = ['name' => basename($f), 'size' => (int)filesize($f), 'time' => (int)filemtime($f)];
        }
        usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
        return $out;
    }

    public static function path(string $name): ?string
    {
        if (!preg_match('/^meridian-backup-[\w.-]+$/', $name)) {
            return null;
        }
        $p = self::dir() . '/' . $name;
        return is_file($p) ? $p : null;
    }

    /** Ältere Sicherungen aufräumen (die neuesten $keep behalten). */
    public static function prune(int $keep = 10): void
    {
        foreach (array_slice(self::list(), $keep) as $b) {
            @unlink(self::dir() . '/' . $b['name']);
        }
    }
}
