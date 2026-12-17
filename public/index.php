<?php
declare(strict_types=1);

// Khaleefah Reload front controller — point your web server document root at public/.
$root = dirname(__DIR__);

if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php';
} else {
    // Fallback PSR-4 autoloader so the app runs before `composer install`.
    spl_autoload_register(static function (string $class) use ($root): void {
        if (str_starts_with($class, 'App\\')) {
            $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
            if (is_file($file)) require $file;
        }
    });
    require $root . '/app/Core/helpers.php';
}

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Env;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Support\Settings;

Env::load($root . '/.env');
$debug = Env::bool('APP_DEBUG', false);
ini_set('display_errors', $debug ? '1' : '0');
error_reporting(E_ALL);
date_default_timezone_set('UTC');

if (!$debug) {
    ini_set('log_errors', '1');
    ini_set('error_log', $root . '/storage/logs/php-error.log');
}

Session::start();

// Security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
header('Cache-Control: no-store, private');

$method = Request::method();
$path = Request::path();

// Serve static assets directly when using PHP's built-in server.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (is_file($file)) return false;
}

try {
    // Ensure database is available and migrated (migrations are idempotent).
    try {
        $pdo = Database::pdo();
        $hasMigrations = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='schema_migrations'")->fetchColumn();
        if (!$hasMigrations) {
            Database::migrate();
            \App\Services\CatalogueService::seedLaunchPlan();
        }
    } catch (\Throwable $e) {
        Logger::error('Bootstrap database error: ' . $e->getMessage());
        if ($debug) throw $e;
    }

    // Maintenance mode (admins and the sign-in page stay reachable).
    $publicInMaintenance = ['/login', '/logout'];
    if (Settings::bool('maintenance_mode') && !Auth::isAdmin() && !in_array($path, $publicInMaintenance, true) && !str_starts_with($path, '/admin')) {
        http_response_code(503);
        View::show('pages/maintenance', ['title' => 'Back soon'], 'layouts/auth', 503);
        exit;
    }

    if ($method === 'POST' && !str_starts_with($path, '/webhooks/')) {
        Csrf::requireValid();
    }

    /** @var Router $router */
    $router = new Router();
    $register = require $root . '/routes/web.php';
    $register($router);

    $router->dispatch($method, $path);
} catch (\Throwable $e) {
    Logger::error('Unhandled exception: ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine(), 'path' => $path]);
    http_response_code(500);
    if ($debug) {
        echo '<pre style="padding:20px;white-space:pre-wrap">' . htmlspecialchars($e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString()) . '</pre>';
    } else {
        try {
            View::show('pages/error', ['title' => 'Something went wrong', 'code' => 500, 'message' => 'We could not complete that request. Please try again or contact support if the issue continues.'], 'layouts/app', 500);
        } catch (\Throwable) {
            echo 'Something went wrong. Please try again later.';
        }
    }
}
