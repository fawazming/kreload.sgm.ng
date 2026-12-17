<?php
declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Env;
use App\Core\Session;
use App\Support\Settings;

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    $base = rtrim((string) Env::get('APP_URL', ''), '/');
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base = $scheme . '://' . $host;
    }
    return $base . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url('/assets/' . ltrim($path, '/'));
}

function settings(string $key, mixed $default = null): mixed
{
    return Settings::get($key, $default);
}

function csrf_field(): string
{
    return Csrf::field();
}

function flash_messages(): array
{
    return Session::takeFlash();
}

function format_dt(?string $utc, string $format = 'M j, Y g:i A'): string
{
    if (!$utc) return '—';
    try {
        $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        $tz = new DateTimeZone((string) settings('timezone', 'Africa/Lagos'));
        return $dt->setTimezone($tz)->format($format);
    } catch (Throwable) {
        return (string) $utc;
    }
}

function status_label(string $status): string
{
    return match ($status) {
        'successful' => 'Successful',
        'pending' => 'Pending',
        'processing' => 'Processing',
        'failed' => 'Failed',
        'reversed' => 'Reversed',
        'refunded' => 'Refunded',
        'unknown' => 'Under review',
        'expired' => 'Expired',
        'created' => 'Created',
        default => ucfirst($status),
    };
}

function status_class(string $status): string
{
    return match ($status) {
        'successful' => 'badge-success',
        'pending', 'processing', 'created' => 'badge-warning',
        'failed', 'reversed', 'expired' => 'badge-danger',
        default => 'badge-muted',
    };
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}
