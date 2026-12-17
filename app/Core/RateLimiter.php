<?php
declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    public static function hit(string $key, int $maxAttempts, int $decaySeconds): bool
    {
        $pdo = Database::pdo();
        $now = time();
        $stmt = $pdo->prepare('SELECT * FROM rate_limits WHERE rl_key = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        if (!$row) {
            $ins = $pdo->prepare('INSERT INTO rate_limits (rl_key, attempts, window_start, expires_at) VALUES (?, 1, ?, ?)');
            $ins->execute([$key, $now, $now + $decaySeconds]);
            return true;
        }
        if ((int) $row['expires_at'] <= $now) {
            $upd = $pdo->prepare('UPDATE rate_limits SET attempts = 1, window_start = ?, expires_at = ? WHERE rl_key = ?');
            $upd->execute([$now, $now + $decaySeconds, $key]);
            return true;
        }
        if ((int) $row['attempts'] >= $maxAttempts) return false;
        $upd = $pdo->prepare('UPDATE rate_limits SET attempts = attempts + 1 WHERE rl_key = ?');
        $upd->execute([$key]);
        return true;
    }

    public static function clear(string $key): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM rate_limits WHERE rl_key = ?');
        $stmt->execute([$key]);
    }

    public static function tooMany(string $key, int $maxAttempts, int $decaySeconds): bool
    {
        return !self::hit($key, $maxAttempts, $decaySeconds);
    }
}
