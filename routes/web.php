<?php
declare(strict_types=1);

use App\Controllers\Admin;
use App\Controllers\AirtimeController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\DataController;
use App\Controllers\HomeController;
use App\Controllers\OrderController;
use App\Controllers\ProfileController;
use App\Controllers\SupportController;
use App\Controllers\WalletController;
use App\Core\Router;

/** @var Router $router */
return static function (Router $router): void {
    // Public
    $router->get('/', [HomeController::class, 'index']);
    $router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
    $router->post('/login', [AuthController::class, 'login'], ['guest']);
    $router->get('/register', [AuthController::class, 'showRegister'], ['guest']);
    $router->post('/register', [AuthController::class, 'register'], ['guest']);
    $router->post('/logout', [AuthController::class, 'logout'], ['auth']);
    $router->get('/forgot-password', [AuthController::class, 'showForgot']);
    $router->post('/forgot-password', [AuthController::class, 'forgot']);
    $router->get('/reset-password', [AuthController::class, 'showReset'], []);
    $router->post('/reset-password', [AuthController::class, 'reset']);
    $router->get('/buy-data', [DataController::class, 'index']);
    $router->get('/buy-airtime', [AirtimeController::class, 'index']);

    // Customer
    $router->get('/dashboard', [DashboardController::class, 'index'], ['auth']);
    $router->post('/buy-data/confirm', [DataController::class, 'confirm'], ['auth']);
    $router->post('/buy-data/purchase', [DataController::class, 'purchase'], ['auth']);
    $router->post('/buy-airtime/confirm', [AirtimeController::class, 'confirm'], ['auth']);
    $router->post('/buy-airtime/purchase', [AirtimeController::class, 'purchase'], ['auth']);
    $router->get('/orders', [OrderController::class, 'index'], ['auth']);
    $router->get('/orders/{id}', [OrderController::class, 'show'], ['auth']);
    $router->get('/orders/{id}/receipt', [OrderController::class, 'receipt'], ['auth']);
    $router->get('/wallet', [WalletController::class, 'index'], ['auth']);
    $router->post('/wallet/fund', [WalletController::class, 'fund'], ['auth']);
    $router->get('/wallet/checkout/{reference}', [WalletController::class, 'checkout'], ['auth']);
    $router->post('/wallet/verify', [WalletController::class, 'verify'], ['auth']);
    $router->get('/payments/rivo/callback', [WalletController::class, 'callback'], ['auth']);
    $router->get('/payments/rivo/{reference}/status', [WalletController::class, 'status'], ['auth']);
    $router->get('/transactions', [WalletController::class, 'transactions'], ['auth']);
    $router->get('/support', [SupportController::class, 'index'], ['auth']);
    $router->post('/support', [SupportController::class, 'store'], ['auth']);
    $router->get('/support/{id}', [SupportController::class, 'show'], ['auth']);
    $router->get('/profile', [ProfileController::class, 'index'], ['auth']);
    $router->post('/profile', [ProfileController::class, 'update'], ['auth']);
    $router->post('/profile/password', [ProfileController::class, 'password'], ['auth']);

    // Admin
    $router->get('/admin', [Admin\DashboardController::class, 'index'], ['admin']);
    $router->post('/admin/server-ip/refresh', [Admin\DashboardController::class, 'refreshServerIp'], ['admin']);
    $router->get('/admin/users', [Admin\UserController::class, 'index'], ['admin']);
    $router->get('/admin/users/{id}', [Admin\UserController::class, 'show'], ['admin']);
    $router->post('/admin/users/{id}/wallet', [Admin\UserController::class, 'adjustWallet'], ['admin']);
    $router->post('/admin/users/{id}/status', [Admin\UserController::class, 'toggleStatus'], ['admin']);
    $router->post('/admin/users/{id}/reset-link', [Admin\UserController::class, 'resetLink'], ['admin']);
    $router->get('/admin/orders', [Admin\OrderController::class, 'index'], ['admin']);
    $router->get('/admin/orders/{id}', [Admin\OrderController::class, 'show'], ['admin']);
    $router->post('/admin/orders/{id}/requery', [Admin\OrderController::class, 'requery'], ['admin']);
    $router->get('/admin/catalogue', [Admin\CatalogueController::class, 'index'], ['admin']);
    $router->post('/admin/catalogue/sync', [Admin\CatalogueController::class, 'sync'], ['admin']);
    $router->post('/admin/catalogue/import', [Admin\CatalogueController::class, 'import'], ['admin']);
    $router->post('/admin/catalogue/bulk', [Admin\CatalogueController::class, 'bulk'], ['admin']);
    $router->post('/admin/catalogue/{id}/category', [Admin\CatalogueController::class, 'updateCategory'], ['admin']);
    $router->post('/admin/catalogue/{id}/toggle', [Admin\CatalogueController::class, 'toggle'], ['admin']);
    $router->post('/admin/catalogue/{id}/pricing', [Admin\CatalogueController::class, 'updatePricing'], ['admin']);
    $router->get('/admin/pricing', [Admin\PricingController::class, 'index'], ['admin']);
    $router->post('/admin/pricing', [Admin\PricingController::class, 'update'], ['admin']);
    $router->get('/admin/airtime', [Admin\AirtimeController::class, 'index'], ['admin']);
    $router->post('/admin/airtime', [Admin\AirtimeController::class, 'update'], ['admin']);
    $router->get('/admin/services', [Admin\ServicesController::class, 'index'], ['admin']);
    $router->post('/admin/services', [Admin\ServicesController::class, 'update'], ['admin']);
    $router->get('/admin/settings', [Admin\SettingsController::class, 'index'], ['admin']);
    $router->post('/admin/settings/test/{type}', [Admin\SettingsController::class, 'test'], ['admin']);
    $router->post('/admin/settings/{group}', [Admin\SettingsController::class, 'update'], ['admin']);
    $router->get('/admin/support', [Admin\SupportController::class, 'index'], ['admin']);
    $router->post('/admin/support/{id}', [Admin\SupportController::class, 'update'], ['admin']);
    $router->get('/admin/audit', [Admin\AuditController::class, 'index'], ['admin']);
    $router->get('/admin/health', [Admin\HealthController::class, 'index'], ['admin']);
    $router->post('/admin/health/reconcile', [Admin\HealthController::class, 'reconcile'], ['admin']);
    $router->get('/admin/export/{type}', [Admin\ExportController::class, 'export'], ['admin']);
};
