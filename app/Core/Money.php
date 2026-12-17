<?php
declare(strict_types=1);

namespace App\Core;

final class Money
{
    /** Convert integer kobo to Naira decimal string (no float money arithmetic). */
    public static function format(int $kobo, bool $symbol = true): string
    {
        $negative = $kobo < 0;
        $kobo = abs($kobo);
        $naira = intdiv($kobo, 100);
        $k = $kobo % 100;
        $formatted = number_format($naira) . ($k > 0 ? '.' . str_pad((string) $k, 2, '0', STR_PAD_LEFT) : '');
        return ($negative ? '-' : '') . ($symbol ? '₦' : '') . $formatted;
    }

    /** Parse a Naira input (string/number) into integer kobo. Returns null if invalid. */
    public static function toKobo(mixed $naira): ?int
    {
        if (is_int($naira)) return $naira * 100;
        $s = trim((string) $naira);
        $s = str_replace([',', '₦', ' '], '', $s);
        if ($s === '' || !preg_match('/^\d+(\.\d{1,2})?$/', $s)) return null;
        $parts = explode('.', $s, 2);
        $whole = (int) $parts[0];
        $frac = isset($parts[1]) ? (int) str_pad($parts[1], 2, '0') : 0;
        if ($whole > 100000000) return null;
        return $whole * 100 + $frac;
    }

    /** Kobo to Naira float string suitable for Rivo API (amounts in Naira). */
    public static function toNairaString(int $kobo): string
    {
        return intdiv($kobo, 100) . '.' . str_pad((string) ($kobo % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function toRivoAmount(int $kobo): float
    {
        return round($kobo / 100, 2);
    }

    /** Convert provider Naira price (string/number) to integer kobo. */
    public static function nairaToKobo(mixed $naira): int
    {
        $s = trim((string) $naira);
        if ($s === '' || !is_numeric($s)) return 0;
        return (int) round(((float) $s) * 100);
    }

    /** Apply percentage markup with integer arithmetic, rounding up to the nearest kobo. */
    public static function addPercent(int $kobo, float|int|string $percent): int
    {
        $basisPoints = (int) round(((float) $percent) * 100); // 10% => 1000 bps
        return (int) ceil($kobo * (10000 + $basisPoints) / 10000);
    }
}
