<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Services\PricingService;
use App\Support\Audit;
use App\Support\Settings;

final class AirtimeController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $allNetworks = PricingService::airtimeNetworks();
        $enabled = PricingService::enabledAirtimeNetworks();
        $previews = [];
        foreach ($allNetworks as $id => $network) {
            $previews[$id] = [
                'network' => $network,
                'enabled' => in_array($id, $enabled, true),
                'quote_1000' => PricingService::airtimeQuote(100000, $id),
                'quote_default' => PricingService::airtimeQuote(10000, $id),
            ];
        }
        $recent = $pdo->query("SELECT o.*, u.name AS user_name, u.email AS user_email FROM orders o JOIN users u ON u.id = o.user_id WHERE o.service = 'airtime' ORDER BY o.id DESC LIMIT 8")->fetchAll();
        $this->render('admin/airtime', [
            'title' => 'Airtime recharge',
            'allNetworks' => $allNetworks,
            'enabledNetworks' => $enabled,
            'previews' => $previews,
            'discountLabel' => PricingService::airtimeDiscountLabel(),
            'recentOrders' => $recent,
        ], 'layouts/admin');
    }

    public function update(): void
    {
        $before = [
            'airtime_enabled' => Settings::get('airtime_enabled'),
            'airtime_discount_type' => Settings::get('airtime_discount_type'),
            'airtime_discount_value' => Settings::get('airtime_discount_value'),
            'airtime_min_naira' => Settings::get('airtime_min_naira'),
            'airtime_max_naira' => Settings::get('airtime_max_naira'),
            'airtime_default_naira' => Settings::get('airtime_default_naira'),
            'airtime_enabled_networks' => Settings::get('airtime_enabled_networks'),
        ];
        $input = [
            'airtime_enabled' => Request::post('airtime_enabled') ? '1' : '0',
            'airtime_discount_type' => Request::str('airtime_discount_type', 'flat'),
            'airtime_discount_value' => Request::str('airtime_discount_value', '1'),
            'airtime_min_naira' => Request::str('airtime_min_naira', '50'),
            'airtime_max_naira' => Request::str('airtime_max_naira', '50000'),
            'airtime_default_naira' => Request::str('airtime_default_naira', '100'),
            'airtime_networks' => (array) Request::post('airtime_networks', []),
        ];
        try {
            $saved = PricingService::saveAirtimeSettings(Auth::id(), $input);
            $this->flash('success', 'Airtime recharge settings saved. Current offer: ' . PricingService::airtimeDiscountLabel());
            unset($before, $saved);
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->redirect('/admin/airtime');
    }
}
