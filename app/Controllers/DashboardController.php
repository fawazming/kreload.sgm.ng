<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Money;
use App\Services\OrderService;
use App\Services\PricingService;
use App\Services\WalletService;
use App\Support\Settings;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $userId = Auth::id();
        $pdo = Database::pdo();
        $wallet = WalletService::ensureWallet($userId);
        $orders = $pdo->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 5');
        $orders->execute([$userId]);
        $recentOrders = $orders->fetchAll();
        $ledger = $pdo->prepare('SELECT * FROM wallet_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 5');
        $ledger->execute([$userId]);
        $recentLedger = $ledger->fetchAll();
        $counts = $pdo->prepare("SELECT
            SUM(CASE WHEN status = 'successful' THEN 1 ELSE 0 END) AS successful,
            SUM(CASE WHEN status IN ('pending','unknown','created') THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status IN ('failed','reversed') THEN 1 ELSE 0 END) AS failed,
            COUNT(*) AS total
            FROM orders WHERE user_id = ?");
        $counts->execute([$userId]);
        $stats = $counts->fetch() ?: [];
        $networks = array_map('intval', array_filter(explode(',', (string) Settings::get('enabled_networks', '1,2,3,4'))));
        $featured = [];
        if ($networks && Settings::bool('data_enabled', true)) {
            $in = implode(',', array_fill(0, count($networks), '?'));
            $q = $pdo->prepare("SELECT * FROM data_plans WHERE active = 1 AND network_id IN ($in) ORDER BY featured DESC, CASE WHEN provider_plan_id = '265' THEN 0 ELSE 1 END, retail_price_kobo ASC LIMIT 4");
            $q->execute($networks);
            $featured = $q->fetchAll();
        }
        $airtimeNetworks = [];
        $airtimeEnabled = Settings::bool('airtime_enabled', true);
        if ($airtimeEnabled) {
            $allNetworks = PricingService::airtimeNetworks();
            foreach (PricingService::enabledAirtimeNetworks() as $networkId) {
                if (isset($allNetworks[$networkId])) $airtimeNetworks[$networkId] = $allNetworks[$networkId];
            }
            if (!$airtimeNetworks) $airtimeEnabled = false;
        }
        $this->render('customer/dashboard', [
            'title' => 'Dashboard',
            'wallet' => $wallet,
            'recentOrders' => $recentOrders,
            'recentLedger' => $recentLedger,
            'stats' => $stats,
            'featuredPlans' => $featured,
            'balanceKobo' => (int) $wallet['balance_kobo'],
            'airtimeEnabled' => $airtimeEnabled,
            'airtimeNetworks' => $airtimeNetworks,
            'airtimeDefault' => (string) Settings::get('airtime_default_naira', '100'),
            'airtimeMin' => (string) Settings::get('airtime_min_naira', '50'),
            'airtimeMax' => (string) Settings::get('airtime_max_naira', '50000'),
            'airtimeDiscountLabel' => PricingService::airtimeDiscountLabel(),
            'marqueeText' => Settings::dashboardMarqueeText(),
            'whatsappChannelUrl' => Settings::whatsappChannelUrl(),
            'whatsappChannelLabel' => Settings::whatsappChannelLabel(),
            'phone' => Auth::user()['phone'] ?? '',
        ]);
    }
}
