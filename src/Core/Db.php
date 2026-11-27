<?php
declare(strict_types=1);

namespace Meridian\Core;

use PDO;

/** Kleine PDO-Hülle. SQL bleibt bewusst portabel (MariaDB + SQLite). */
final class Db
{
    private static ?PDO $pdo = null;
    private static string $driver = 'mysql';

    public static function connect(array $cfg): PDO
    {
        self::$driver = $cfg['driver'] ?? 'mysql';
        if (self::$driver === 'sqlite') {
            $pdo = new PDO('sqlite:' . $cfg['path']);
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA journal_mode = WAL');
        } else {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $cfg['host'] ?? 'localhost', (int)($cfg['port'] ?? 3306), $cfg['name']);
            $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'"]);
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        return self::$pdo = $pdo;
    }

    public static function pdo(): PDO
    {
        if (!self::$pdo) {
            throw new \RuntimeException('Datenbank nicht verbunden.');
        }
        return self::$pdo;
    }

    public static function driver(): string
    {
        return self::$driver;
    }

    public static function run(string $sql, array $params = []): \PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', $cols),
            implode(', ', array_map(fn($c) => ':' . $c, $cols)));
        self::run($sql, array_combine(array_map(fn($c) => ':' . $c, $cols), array_values($data)));
        return (int)self::pdo()->lastInsertId();
    }

    /** @param array $where Spalte => Wert (UND-verknüpft) */
    public static function update(string $table, array $data, array $where): int
    {
        $params = [];
        $set = [];
        foreach ($data as $k => $v) {
            $set[] = "$k = :s_$k";
            $params[":s_$k"] = $v;
        }
        $cond = [];
        foreach ($where as $k => $v) {
            $cond[] = "$k = :w_$k";
            $params[":w_$k"] = $v;
        }
        return self::run(sprintf('UPDATE %s SET %s WHERE %s', $table, implode(', ', $set), implode(' AND ', $cond)), $params)->rowCount();
    }

    public static function tx(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn(); // verschachtelt: äußere Transaktion entscheidet
        }
        $pdo->beginTransaction();
        try {
            $r = $fn();
            $pdo->commit();
            return $r;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Platzhalter für IN (...) erzeugen. */
    public static function in(array $values): string
    {
        return $values ? implode(',', array_fill(0, count($values), '?')) : 'NULL';
    }

    /**
     * Alle noch nicht ausgeführten Migrationen (database/migrations/NNN_name.sql) einspielen.
     * @return string[] neu ausgeführte Migrationen
     */
    public static function migrateAll(string $dir): array
    {
        self::pdo()->exec('CREATE TABLE IF NOT EXISTS hr_schema_migrations (name VARCHAR(190) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL)');
        $applied = array_column(self::all('SELECT name FROM hr_schema_migrations'), 'name');
        if (!$applied && self::tableExists('hr_companies')) {
            // Installation aus der Zeit vor dem Migrationssystem: MVP-Schema gilt als eingespielt
            self::insert('hr_schema_migrations', ['name' => '001_mvp', 'applied_at' => gmdate('Y-m-d H:i:s')]);
            $applied[] = '001_mvp';
        }
        $files = glob(rtrim($dir, '/') . '/*.sql') ?: [];
        sort($files);
        $ran = [];
        foreach ($files as $file) {
            $name = basename($file, '.sql');
            if (in_array($name, $applied, true)) {
                continue;
            }
            self::migrate($file);
            self::insert('hr_schema_migrations', ['name' => $name, 'applied_at' => gmdate('Y-m-d H:i:s')]);
            $ran[] = $name;
        }
        return $ran;
    }

    public static function tableExists(string $table): bool
    {
        try {
            self::pdo()->query("SELECT 1 FROM $table LIMIT 1");
            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    /** Schema-Datei für den aktiven Treiber aufbereiten und ausführen. */
    public static function migrate(string $schemaFile): void
    {
        $sql = file_get_contents($schemaFile);
        $sql = preg_replace('/--[^\n]*/', '', $sql); // auch Kommentare am Zeilenende (können „;“ enthalten)
        if (self::$driver === 'sqlite') {
            $sql = str_replace(['{PK}', '{ENGINE}'], ['INTEGER PRIMARY KEY AUTOINCREMENT', ''], $sql);
        } else {
            $sql = str_replace(['{PK}', '{ENGINE}'],
                ['INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY', 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'], $sql);
        }
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            self::pdo()->exec($stmt);
        }
    }
}
