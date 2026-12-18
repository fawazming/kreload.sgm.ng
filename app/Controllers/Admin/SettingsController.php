<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Request;
use App\Services\NotificationService;
use App\Services\PaymentService;
use App\Services\Provider\GladTidingsProvider;
use App\Support\Audit;
use App\Support\Settings;

final class SettingsController extends Controller
{
    public function index(): void
    {
        $this->render('admin/settings', [
            'title' => 'Settings',
            'configured' => [
                'gladtidings_api_token' => Settings::isSecretConfigured('gladtidings_api_token'),
                'rivo_api_key' => Settings::isSecretConfigured('rivo_api_key'),
                'rivo_webhook_secret' => Settings::isSecretConfigured('rivo_webhook_secret'),
                'telegram_bot_token' => Settings::isSecretConfigured('telegram_bot_token'),
            ],
            'telegramEvents' => Settings::events(),
            'notificationLogs' => \App\Core\Database::pdo()->query('SELECT * FROM notification_logs ORDER BY id DESC LIMIT 8')->fetchAll(),
        ], 'layouts/admin');
    }

    public function update(string $group): void
    {
        $before = [];
        $after = [];
        try {
            $pairs = match ($group) {
                'provider' => $this->providerPairs(),
                'rivo' => $this->rivoPairs(),
                'telegram' => $this->telegramPairs(),
                'site' => $this->sitePairs(),
                default => throw new \InvalidArgumentException('Unknown settings group.'),
            };
            foreach ($pairs as $k => $v) {
                $before[$k] = self::safeValue($k, Settings::get($k));
                $after[$k] = self::safeValue($k, $v);
                Settings::set($k, $v);
            }
            if ($group === 'provider') {
                Settings::set('mock_outcome', Settings::get('mock_outcome', 'successful'));
            }
            Audit::log(Auth::id(), 'settings.' . $group, 'settings', $group, $before, $after);
            $this->flash('success', ucfirst($group) . ' settings saved.');
        } catch (\Throwable $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->redirect('/admin/settings');
    }

    private static function safeValue(string $key, mixed $value): mixed
    {
        if (preg_match('/token|secret|api_key/i', $key)) return $value ? '[configured]' : '[not set]';
        return $value;
    }

    private function urlField(string $key, string $default): string
    {
        $v = rtrim(Request::str($key, ''), '/');
        if ($v === '') return $default;
        if (!filter_var($v, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $v)) {
            throw new \InvalidArgumentException("Invalid URL for {$key}.");
        }
        return $v;
    }

    private function pathField(string $key, string $default): string
    {
        $v = trim(Request::str($key, ''));
        if ($v === '') return $default;
        if ($v[0] !== '/' || str_contains($v, '..')) throw new \InvalidArgumentException("Path for {$key} must start with '/'.");
        return $v;
    }

    private function providerPairs(): array
    {
        $pairs = [
            'gladtidings_enabled' => Request::post('gladtidings_enabled') ? '1' : '0',
            'provider_mode' => Request::str('provider_mode') === 'mock' ? 'mock' : 'live',
            'provider_name' => Request::str('provider_name', 'GladTidings Infrastructure'),
            'gladtidings_base_url' => $this->urlField('gladtidings_base_url', 'https://www.gladtidingsdata.com'),
            'gladtidings_auth_scheme' => in_array(Request::str('gladtidings_auth_scheme'), ['token', 'bearer', 'raw'], true) ? Request::str('gladtidings_auth_scheme') : 'token',
            'gladtidings_data_plans_path' => $this->pathField('gladtidings_data_plans_path', '/api/services/'),
            'gladtidings_data_purchase_path' => $this->pathField('gladtidings_data_purchase_path', '/api/data/'),
            'gladtidings_data_status_path' => $this->pathField('gladtidings_data_status_path', '/api/data/requery/'),
            'gladtidings_wallet_path' => $this->pathField('gladtidings_wallet_path', '/api/v2/Wallet_summary/'),
            'gladtidings_user_path' => $this->pathField('gladtidings_user_path', '/api/user/'),
            'gladtidings_connect_timeout' => (string) max(2, min(60, (int) Request::str('gladtidings_connect_timeout', '10'))),
            'gladtidings_timeout' => (string) max(5, min(120, (int) Request::str('gladtidings_timeout', '30'))),
            'gladtidings_ported_number' => Request::post('gladtidings_ported_number') ? '1' : '0',
            'provider_price_source' => in_array(Request::str('provider_price_source'), ['api_price', 'plan_amount', 'Affilliate_price', 'TopUser_price', 'superuser_price', 'gold_price'], true) ? Request::str('provider_price_source') : 'api_price',
        ];
        $token = trim((string) Request::post('gladtidings_api_token', ''));
        if ($token !== '') $pairs['gladtidings_api_token'] = $token;
        return $pairs;
    }

    private function rivoPairs(): array
    {
        $pairs = [
            'rivo_enabled' => Request::post('rivo_enabled') ? '1' : '0',
            'rivo_base_url' => $this->urlField('rivo_base_url', 'https://rivo.rayyantech.com.ng'),
        ];
        $key = trim((string) Request::post('rivo_api_key', ''));
        if ($key !== '') {
            if (!str_starts_with($key, 'pgsk_')) throw new \InvalidArgumentException('Rivo API key format looks invalid (expected pgsk_...).');
            $pairs['rivo_api_key'] = $key;
        }
        $secret = trim((string) Request::post('rivo_webhook_secret', ''));
        if ($secret !== '') $pairs['rivo_webhook_secret'] = $secret;
        return $pairs;
    }

    private function telegramPairs(): array
    {
        $allowed = ['new_user', 'wallet_funded', 'order_successful', 'order_failed', 'order_pending', 'support_ticket', 'password_reset_request'];
        $events = array_values(array_intersect($allowed, array_map('strval', (array) Request::post('telegram_events', []))));
        $pairs = [
            'telegram_enabled' => Request::post('telegram_enabled') ? '1' : '0',
            'telegram_chat_id' => trim(Request::str('telegram_chat_id', '')),
            'telegram_events' => json_encode($events),
        ];
        $token = trim((string) Request::post('telegram_bot_token', ''));
        if ($token !== '') $pairs['telegram_bot_token'] = $token;
        return $pairs;
    }

    /** Plain text with tags stripped, whitespace collapsed and a safe length cap. */
    private function limitedText(string $value, int $maxLength): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($value)) ?? '');
        return function_exists('mb_substr') ? mb_substr($clean, 0, $maxLength, 'UTF-8') : substr($clean, 0, $maxLength);
    }

    private function sitePairs(): array
    {
        $pairs = [
            'site_name' => Request::str('site_name', 'Khaleefah Reload') ?: 'Khaleefah Reload',
            'tagline' => Request::str('tagline', 'Stay Connected. Stay Reloaded.'),
            'support_email' => Request::str('support_email', ''),
            'support_phone' => Request::str('support_phone', ''),
            'support_whatsapp' => Request::str('support_whatsapp', ''),
            'currency' => Request::str('currency', 'NGN') ?: 'NGN',
            'dashboard_marquee_enabled' => Request::post('dashboard_marquee_enabled') ? '1' : '0',
            'dashboard_marquee_text' => $this->limitedText(Request::str('dashboard_marquee_text', ''), 280),
            'whatsapp_channel_url' => Settings::validateWhatsappChannelUrl(Request::str('whatsapp_channel_url', '')),
            'whatsapp_channel_label' => $this->limitedText(Request::str('whatsapp_channel_label', 'Join our WhatsApp channel'), 60) ?: 'Join our WhatsApp channel',
        ];
        if ($pairs['support_email'] !== '' && !filter_var($pairs['support_email'], FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Support email is invalid.');
        }
        $tz = Request::str('timezone', 'Africa/Lagos');
        $pairs['timezone'] = in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : 'Africa/Lagos';
        foreach (['brand_ink', 'brand_lime', 'brand_paper', 'brand_cream', 'brand_muted', 'brand_border'] as $colorKey) {
            $v = Request::str($colorKey, (string) Settings::get($colorKey, '#191917'));
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $v)) $pairs[$colorKey] = strtoupper($v);
        }
        foreach (['logo', 'favicon'] as $imgKey) {
            $v = Request::str($imgKey, (string) Settings::get($imgKey, '/assets/img/logo.png'));
            if (preg_match('#^(/|https?://)#i', $v) && !str_contains($v, '..')) $pairs[$imgKey] = $v;
        }
        return $pairs;
    }

    public function test(string $type): void
    {
        if ($type === 'provider') {
            $res = (new GladTidingsProvider())->testConnection();
            if ($res->success && !(new GladTidingsProvider())->isMock()) {
                $wallet = (new GladTidingsProvider())->getWalletSummary();
                $msg = $res->message . ($wallet->success ? ' Wallet summary reachable.' : ' Wallet check: ' . $wallet->message);
            } else {
                $msg = $res->message;
            }
            $ok = $res->success;
        } elseif ($type === 'rivo') {
            $res = (new PaymentService())->testConnection();
            $ok = $res['ok'];
            $msg = $res['message'];
        } elseif ($type === 'telegram') {
            $res = NotificationService::test();
            $ok = $res['ok'];
            $msg = $res['message'];
        } else {
            $ok = false;
            $msg = 'Unknown connection test.';
        }
        Audit::log(Auth::id(), 'settings.test.' . $type, 'provider', $type, null, ['ok' => $ok]);
        $this->flash($ok ? 'success' : 'error', $msg);
        $this->redirect('/admin/settings');
    }
}
