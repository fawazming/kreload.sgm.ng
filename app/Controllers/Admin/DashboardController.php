<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Database;
use App\Services\CatalogueService;
use App\Services\OrderService;
use App\Services\PricingService;
use App\Services\ServerIpService;
use App\Support\Settings;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $range = max(1, min(365, (int) (\App\Core\Request::query('days', '30'))));
        $since = gmdate('Y-m-d H:i:s', time() - $range * 86400);

        $metrics = [
            'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
            'orders_range' => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE created_at >= " . $pdo->quote($since))->fetchColumn(),
            'successful_volume_kobo' => (int) $pdo->query("SELECT COALESCE(SUM(amount_kobo),0) FROM orders WHERE status = 'successful'")->fetchColumn(),
            'sales_range_kobo' => (int) $pdo->query("SELECT COALESCE(SUM(amount_kobo),0) FROM orders WHERE status = 'successful' AND created_at >= " . $pdo->quote($since))->fetchColumn(),
            'failed' => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('failed','reversed')")->fetchColumn(),
            'pending' => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('created','pending','unknown')")->fetchColumn(),
            'wallet_liabilities_kobo' => (int) $pdo->query('SELECT COALESCE(SUM(balance_kobo),0) FROM wallets')->fetchColumn(),
            'funding_range_kobo' => (int) $pdo->query("SELECT COALESCE(SUM(amount_kobo),0) FROM payments WHERE status = 'successful' AND created_at >= " . $pdo->quote($since))->fetchColumn(),
            'airtime_orders_range' => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE service = 'airtime' AND created_at >= " . $pdo->quote($since))->fetchColumn(),
            'airtime_sales_range_kobo' => (int) $pdo->query("SELECT COALESCE(SUM(amount_kobo),0) FROM orders WHERE service = 'airtime' AND status = 'successful' AND created_at >= " . $pdo->quote($since))->fetchColumn(),
        ];
        $airtimeEnabled = Settings::bool('airtime_enabled', true);
        $enabledAirtime = PricingService::enabledAirtimeNetworks();
        $previewNetwork = $enabledAirtime[0] ?? 1;
        $airtimeExample = PricingService::airtimeQuote(100000, $previewNetwork);
        $range = (int) $range;
        $recentOrders = $pdo->query('SELECT o.*, u.name AS user_name, u.email AS user_email FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC LIMIT 8')->fetchAll();
        $recentUsers = $pdo->query('SELECT id, name, email, phone, status, created_at FROM users ORDER BY id DESC LIMIT 6')->fetchAll();
        $pendingOrders = $pdo->query("SELECT * FROM orders WHERE status IN ('pending','unknown') ORDER BY id DESC LIMIT 5")->fetchAll();
        $this->render('admin/dashboard', [
            'title' => 'Admin dashboard',
            'metrics' => $metrics,
            'range' => $range,
            'recentOrders' => $recentOrders,
            'recentUsers' => $recentUsers,
            'pendingOrders' => $pendingOrders,
            'lastSync' => CatalogueService::lastSync(),
            'stale' => OrderService::stalePendingReport(),
            'lastReconcile' => Settings::get('last_reconcile_at'),
            'airtimeEnabled' => $airtimeEnabled,
            'airtimeEnabledNetworks' => $enabledAirtime,
            'airtimeExample' => $airtimeExample,
            'airtimeDiscountLabel' => PricingService::airtimeDiscountLabel(),
            'serverIp' => ServerIpService::current(),
        ], 'layouts/admin');
    }

    public function refreshServerIp(): void
    {
        $result = ServerIpService::current(true);
        if ($result['confirmed'] && $result['error'] === '') {
            $this->flash('success', 'Server outbound IP confirmed: ' . $result['ip'] . ' (' . $result['sources'] . ' of 3 IP checkers agreed).');
        } elseif ($result['confirmed']) {
            $this->flash('warning', 'Could not confirm a current IP right now; showing last confirmed ' . $result['ip'] . '. ' . $result['error']);
        } else {
            $this->flash('error', 'Could not confirm the server outbound IP. ' . $result['error']);
        }
        $this->redirect('/admin');
    }
}
