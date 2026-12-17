<?php
declare(strict_types=1);

namespace App\Core;

final class Logger
{
    private static array $sensitive = ['token', 'secret', 'password', 'authorization', 'api_key', 'apikey', 'x-api-key', 'cookie', 'session'];

    public static function write(string $level, string $message, array $context = []): void
    {
        $context = self::sanitize($context);
        $line = sprintf("[%s] %s: %s%s\n", gmdate('c'), strtoupper($level), $message, $context ? ' ' . json_encode($context, JSON_UNESCAPED_SLASHES) : '');
        $dir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        @file_put_contents($dir . '/app-' . gmdate('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    public static function info(string $m, array $c = []): void { self::write('info', $m, $c); }
    public static function warning(string $m, array $c = []): void { self::write('warning', $m, $c); }
    public static function error(string $m, array $c = []): void { self::write('error', $m, $c); }

    public static function sanitize(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $key = strtolower((string) $k);
            if (in_array($key, self::$sensitive, true) || preg_match('/token|secret|password|authorization|api[_-]?key|cookie/i', $key)) {
                $out[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $out[$k] = self::sanitize($v);
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    public static function recentErrors(int $limit = 10): array
    {
        $files = glob(dirname(__DIR__, 2) . '/storage/logs/app-*.log') ?: [];
        rsort($files);
        $lines = [];
        foreach ($files as $f) {
            foreach (array_reverse(file($f, FILE_IGNORE_NEW_LINES) ?: []) as $line) {
                if (stripos($line, 'ERROR') !== false) $lines[] = $line;
                if (count($lines) >= $limit) break 2;
            }
        }
        return $lines;
    }
}
