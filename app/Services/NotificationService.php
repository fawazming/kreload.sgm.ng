<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Support\Settings;

final class NotificationService
{
    /** Send a Telegram notification for an event, if enabled and subscribed in admin settings. */
    public static function notify(string $event, string $message): bool
    {
        if (!self::shouldSend($event)) return false;
        return self::sendRaw($event, $message);
    }

    public static function shouldSend(string $event): bool
    {
        if (!Settings::bool('telegram_enabled')) return false;
        if (trim((string) Settings::get('telegram_bot_token', '')) === '') return false;
        if (trim((string) Settings::get('telegram_chat_id', '')) === '') return false;
        return in_array($event, Settings::events(), true);
    }

    public static function sendRaw(string $event, string $message): bool
    {
        $token = trim((string) Settings::get('telegram_bot_token', ''));
        $chatId = trim((string) Settings::get('telegram_chat_id', ''));
        if ($token === '' || $chatId === '') {
            self::log($event, 'skipped', 'Telegram bot token or chat ID not configured.');
            return false;
        }
        $url = 'https://api.telegram.org/bot' . $token . '/sendMessage';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'chat_id' => $chatId,
                'text' => $message,
                'disable_web_page_preview' => true,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $raw = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $ok = $raw !== false && $http >= 200 && $http < 300 && is_array($decoded) && ($decoded['ok'] ?? false) === true;
        if ($ok) {
            self::log($event, 'sent', 'HTTP ' . $http);
        } else {
            $detail = $err !== '' ? $err : ('HTTP ' . $http . ' ' . (is_array($decoded) ? ($decoded['description'] ?? '') : 'unexpected response'));
            self::log($event, 'failed', substr($detail, 0, 300));
            Logger::warning('Telegram notification failed', ['event' => $event, 'http' => $http, 'detail' => substr($detail, 0, 200)]);
        }
        return $ok;
    }

    public static function test(): array
    {
        $site = (string) Settings::get('site_name', 'Khaleefah Reload');
        $ok = self::sendRaw('test', "✅ {$site} Telegram test notification.\nYour notification settings are working.");
        return ['ok' => $ok, 'message' => $ok ? 'Test message sent to Telegram.' : 'Telegram test failed. Check bot token, chat ID and logs.'];
    }

    public static function log(string $event, string $status, string $detail): void
    {
        try {
            $s = Database::pdo()->prepare('INSERT INTO notification_logs (channel, event, status, detail, created_at) VALUES (?, ?, ?, ?, ?)');
            $s->execute(['telegram', $event, $status, $detail, Database::now()]);
        } catch (\Throwable) {
            $s = Database::pdo()->prepare('INSERT INTO admin_audit_logs (actor_id, action, target_type, target_id, before_json, after_json, created_at) VALUES (NULL, ?, ?, ?, NULL, ?, ?)');
            $s->execute(['telegram.' . $status, 'notification', $event, json_encode(['detail' => $detail]), Database::now()]);
        }
    }

    public static function siteName(): string
    {
        return (string) Settings::get('site_name', 'Khaleefah Reload');
    }
}

