<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Database;
use App\Core\Env;

final class Settings
{
    private static ?array $cache = null;

    public static function defaults(): array
    {
        return [
            'site_name' => (string) Env::get('APP_NAME', 'Khaleefah Reload'),
            'tagline' => 'Stay Connected. Stay Reloaded.',
            'logo' => '/assets/img/logo.png',
            'favicon' => '/assets/img/favicon.png',
            'brand_ink' => '#191917',
            'brand_lime' => '#C4F241',
            'brand_paper' => '#FBFAF6',
            'brand_cream' => '#F3FDD9',
            'brand_muted' => '#77786F',
            'brand_border' => '#E7E8DF',
            'support_email' => '',
            'support_phone' => '',
            'support_whatsapp' => '',
            // Customer dashboard notification marquee and WhatsApp channel button.
            'dashboard_marquee_enabled' => '0',
            'dashboard_marquee_text' => '',
            'whatsapp_channel_url' => '',
            'whatsapp_channel_label' => 'Join our WhatsApp channel',
            'currency' => (string) Env::get('APP_CURRENCY', 'NGN'),
            'timezone' => (string) Env::get('APP_TIMEZONE', 'Africa/Lagos'),
            'maintenance_mode' => '0',
            'registration_enabled' => '1',
            'guest_browse' => '1',
            'global_markup_percent' => '10',
            'network_markups' => '{}',
            'catalogue_cache_minutes' => '360',
            'reconcile_interval_minutes' => '10',
            'reconcile_max_age_minutes' => '180',
            'data_enabled' => '1',
            'enabled_networks' => '1,2,3,4',
            'min_funding_naira' => '100',
            'max_funding_naira' => '500000',
            'launch_plan_id' => '265',
            'featured_plan_ids' => '265',
            'min_purchase_naira' => '0',
            'max_purchase_naira' => '0',

            // Airtime recharge (GladTidings /api/topup/). Default: flat ₦1 off (pay ₦999 for ₦1,000).
            'airtime_enabled' => '1',
            'airtime_discount_type' => 'flat',
            'airtime_discount_value' => '1',
            'airtime_min_naira' => '50',
            'airtime_max_naira' => '50000',
            'airtime_default_naira' => '100',
            'airtime_enabled_networks' => '1,2,3,6',
            'airtime_type' => 'VTU',

            // Cached public egress IP confirmed from independent IP checkers (GladTidings whitelist aid).
            'server_public_ip' => '',
            'server_public_ip_checked_at' => '',
            'server_public_ip_sources' => '0',
            'server_public_ip_last_attempt_at' => '',
            'server_public_ip_last_error' => '',

            // GladTidings provider
            'provider_name' => 'GladTidings Infrastructure',
            'provider_mode' => Env::bool('GLADTIDINGS_MOCK', false) ? 'mock' : 'live',
            'gladtidings_enabled' => Env::bool('GLADTIDINGS_ENABLED', true) ? '1' : '0',
            'gladtidings_base_url' => (string) Env::get('GLADTIDINGS_BASE_URL', 'https://www.gladtidingsdata.com'),
            'gladtidings_api_token' => (string) Env::get('GLADTIDINGS_API_TOKEN', ''),
            'gladtidings_auth_scheme' => (string) Env::get('GLADTIDINGS_AUTH_SCHEME', 'token'),
            'gladtidings_data_plans_path' => (string) Env::get('GLADTIDINGS_DATA_PLANS_PATH', '/api/services/'),
            'gladtidings_data_purchase_path' => (string) Env::get('GLADTIDINGS_DATA_PURCHASE_PATH', '/api/data/'),
            'gladtidings_data_status_path' => (string) Env::get('GLADTIDINGS_DATA_STATUS_PATH', '/api/data/requery/'),
            'gladtidings_airtime_purchase_path' => (string) Env::get('GLADTIDINGS_AIRTIME_PURCHASE_PATH', '/api/topup/'),
            'gladtidings_airtime_status_path' => (string) Env::get('GLADTIDINGS_AIRTIME_STATUS_PATH', '/api/topup/'),
            'gladtidings_wallet_path' => (string) Env::get('GLADTIDINGS_WALLET_PATH', '/api/v2/Wallet_summary/'),
            'gladtidings_user_path' => (string) Env::get('GLADTIDINGS_USER_PATH', '/api/user/'),
            'gladtidings_connect_timeout' => (string) Env::get('GLADTIDINGS_CONNECT_TIMEOUT', '10'),
            'gladtidings_timeout' => (string) Env::get('GLADTIDINGS_TIMEOUT', '30'),
            'gladtidings_ported_number' => '1',
            'provider_price_source' => (string) Env::get('GLADTIDINGS_PRICE_SOURCE', 'api_price'),

            // Rivo payment gateway
            'rivo_enabled' => Env::bool('RIVO_ENABLED', true) ? '1' : '0',
            'rivo_base_url' => (string) Env::get('RIVO_BASE_URL', 'https://rivo.rayyantech.com.ng/'),
            'rivo_api_key' => (string) Env::get('RIVO_API_KEY', ''),
            'rivo_webhook_secret' => (string) Env::get('RIVO_WEBHOOK_SECRET', ''),

            // Telegram notifications
            'telegram_enabled' => Env::bool('TELEGRAM_ENABLED', false) ? '1' : '0',
            'telegram_bot_token' => (string) Env::get('TELEGRAM_BOT_TOKEN', ''),
            'telegram_chat_id' => (string) Env::get('TELEGRAM_CHAT_ID', ''),
            'telegram_events' => json_encode(['new_user', 'wallet_funded', 'order_successful', 'order_failed', 'support_ticket']),
        ];
    }

    private static function load(): array
    {
        if (self::$cache !== null) return self::$cache;
        self::$cache = self::defaults();
        try {
            $rows = Database::pdo()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
            foreach ($rows as $r) {
                if ($r['setting_value'] !== null) self::$cache[$r['setting_key']] = $r['setting_value'];
            }
        } catch (\Throwable) {
            // Database may not be migrated yet; fall back to defaults.
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::load();
        return $all[$key] ?? $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        if ($v === null || $v === '') return $default;
        return filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }

    public static function all(): array
    {
        return self::load();
    }

    public static function set(string $key, mixed $value): void
    {
        $stmt = Database::pdo()->prepare('INSERT INTO settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)
            ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = excluded.updated_at');
        $stmt->execute([$key, $value === null ? '' : (string) $value, Database::now()]);
        $all = self::load();
        $all[$key] = $value === null ? '' : (string) $value;
        self::$cache = $all;
    }

    public static function setMany(array $pairs): void
    {
        Database::transaction(function () use ($pairs) {
            foreach ($pairs as $k => $v) self::set($k, $v);
        });
    }

    /** Announcement text for the customer dashboard marquee; blank means the marquee is hidden. */
    public static function dashboardMarqueeText(): string
    {
        if (!self::bool('dashboard_marquee_enabled')) return '';
        return trim((string) self::get('dashboard_marquee_text', ''));
    }

    /**
     * Validate an admin-configured WhatsApp channel URL. Blank clears the setting.
     *
     * @throws \InvalidArgumentException when the URL is not a safe HTTPS WhatsApp link
     */
    public static function validateWhatsappChannelUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') return '';
        if (!filter_var($url, FILTER_VALIDATE_URL) || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            throw new \InvalidArgumentException('WhatsApp channel URL must be a valid https:// link.');
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $allowed = $host === 'whatsapp.com' || str_ends_with($host, '.whatsapp.com') || $host === 'wa.me' || str_ends_with($host, '.wa.me');
        if (!$allowed) {
            throw new \InvalidArgumentException('WhatsApp channel URL must point to whatsapp.com, chat.whatsapp.com or wa.me.');
        }
        return $url;
    }

    /** Stored WhatsApp channel URL, or blank if unset/invalid. */
    public static function whatsappChannelUrl(): string
    {
        try {
            return self::validateWhatsappChannelUrl((string) self::get('whatsapp_channel_url', ''));
        } catch (\Throwable) {
            return '';
        }
    }

    public static function whatsappChannelLabel(): string
    {
        $label = trim((string) self::get('whatsapp_channel_label', ''));
        return $label !== '' ? $label : 'Join our WhatsApp channel';
    }

    public static function resetCache(): void { self::$cache = null; }

    public static function isSecretConfigured(string $key): bool
    {
        $v = (string) self::get($key, '');
        return trim($v) !== '';
    }

    public static function events(): array
    {
        $decoded = json_decode((string) self::get('telegram_events', '[]'), true);
        return is_array($decoded) ? $decoded : [];
    }
}
