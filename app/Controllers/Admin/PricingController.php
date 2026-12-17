<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Services\PricingService;
use App\Support\Audit;

final class PricingController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $plans = $pdo->query("SELECT * FROM data_plans WHERE active = 1 ORDER BY featured DESC, CASE WHEN provider_plan_id = '265' THEN 0 ELSE 1 END, network_id, CAST(provider_plan_id AS INTEGER) LIMIT 150")->fetchAll();
        $this->render('admin/pricing', [
            'title' => 'Pricing & markup',
            'globalPercent' => PricingService::globalMarkupPercent(),
            'networkMarkups' => PricingService::networkMarkups(),
            'plans' => $plans,
            'networks' => [1 => 'MTN', 2 => 'Airtel', 3 => 'Glo', 4 => '9mobile'],
        ], 'layouts/admin');
    }

    public function update(): void
    {
        $action = Request::str('action');
        try {
            if ($action === 'global') {
                PricingService::setGlobalPercent(Auth::id(), Request::str('percent'));
                $this->flash('success', 'Global percentage markup updated and all prices recalculated.');
            } elseif ($action === 'network') {
                PricingService::setNetworkPercent(Auth::id(), Request::int('network_id'), Request::str('percent'));
                $this->flash('success', 'Network markup updated.');
            } else {
                $this->flash('error', 'Unknown pricing action.');
            }
        } catch (\Throwable $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->redirect('/admin/pricing');
    }
}
