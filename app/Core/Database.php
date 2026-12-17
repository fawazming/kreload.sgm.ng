<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function path(): string
    {
        $p = (string) Env::get('DB_DATABASE', 'storage/database/khaleefah.sqlite');
        if (!str_starts_with($p, '/') && !preg_match('/^[A-Za-z]:[\\\\\/]/', $p)) {
            $p = dirname(__DIR__, 2) . '/' . ltrim($p, '/\\');
        }
        return $p;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) return self::$pdo;
        $path = self::path();
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        try {
            $pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            try { $pdo->exec('PRAGMA journal_mode = WAL'); } catch (PDOException) {}
            self::$pdo = $pdo;
            return $pdo;
        } catch (PDOException $e) {
            Logger::error('Database connection failed: ' . $e->getMessage());
            throw new \RuntimeException('Database is unavailable.');
        }
    }

    public static function reset(): void
    {
        self::$pdo = null;
    }

    public static function migrate(): array
    {
        $pdo = self::pdo();
        $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
            version TEXT PRIMARY KEY,
            applied_at TEXT NOT NULL
        )");
        $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = glob(dirname(__DIR__, 2) . '/database/migrations/*.sql');
        sort($files);
        $ran = [];
        foreach ($files as $file) {
            $version = basename($file);
            if (in_array($version, $applied, true)) continue;
            $sql = file_get_contents($file);
            if ($sql === false) continue;
            $pdo->beginTransaction();
            try {
                $pdo->exec($sql);
                $stmt = $pdo->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)');
                $stmt->execute([$version, gmdate('c')]);
                $pdo->commit();
                $ran[] = $version;
            } catch (\Throwable $e) {
                $pdo->rollBack();
                throw new \RuntimeException("Migration failed ($version): " . $e->getMessage(), 0, $e);
            }
        }
        return $ran;
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) return $fn($pdo);
        $pdo->beginTransaction();
        try {
            $result = $fn($pdo);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    private static bool $immediateActive = false;

    /** Execute $fn inside a BEGIN IMMEDIATE transaction (safe write lock for money operations). */
    public static function immediate(callable $fn): mixed
    {
        $pdo = self::pdo();
        if (self::$immediateActive || $pdo->inTransaction()) {
            return $fn($pdo);
        }
        $pdo->exec('BEGIN IMMEDIATE');
        self::$immediateActive = true;
        try {
            $result = $fn($pdo);
            $pdo->exec('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            try { $pdo->exec('ROLLBACK'); } catch (\Throwable) {}
            throw $e;
        } finally {
            self::$immediateActive = false;
        }
    }

    public static function backup(string $targetDir): string
    {
        $targetDir = rtrim($targetDir, '/\\');
        if (!is_dir($targetDir)) @mkdir($targetDir, 0775, true);
        $file = $targetDir . '/khaleefah-' . gmdate('Ymd-His') . '.sqlite';
        $pdo = self::pdo();
        // VACUUM INTO produces a consistent backup even under WAL.
        $stmt = $pdo->prepare('VACUUM INTO ?');
        $stmt->execute([$file]);
        return $file;
    }
}
