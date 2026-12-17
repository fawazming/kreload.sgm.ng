<?php
declare(strict_types=1);

$root = dirname(__DIR__);
if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class) use ($root): void {
        if (str_starts_with($class, 'App\\')) {
            $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
            if (is_file($file)) require $file;
        }
    });
    require $root . '/app/Core/helpers.php';
}

// Never touch the real database or load production .env during tests.
$GLOBALS['TEST_DB'] = $root . '/storage/database/test-' . getmypid() . '-' . bin2hex(random_bytes(3)) . '.sqlite';
putenv('DB_DATABASE=' . $GLOBALS['TEST_DB']);
putenv('APP_ENV=testing');
putenv('APP_DEBUG=false');
putenv('APP_URL=http://test.local');
putenv('APP_TIMEZONE=Africa/Lagos');
putenv('APP_CURRENCY=NGN');
putenv('SESSION_SECURE=false');
putenv('GLADTIDINGS_ENABLED=false');
putenv('GLADTIDINGS_API_TOKEN=');
putenv('RIVO_ENABLED=false');
putenv('RIVO_API_KEY=');
putenv('TELEGRAM_ENABLED=false');
putenv('TELEGRAM_BOT_TOKEN=');
date_default_timezone_set('UTC');
