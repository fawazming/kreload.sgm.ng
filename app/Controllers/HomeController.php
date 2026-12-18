<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Env;
use App\Core\Money;
use App\Services\CatalogueService;
use App\Services\PricingService;
use App\Support\Settings;

final class HomeController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $networks = array_map('intval', array_filter(explode(',', (string) Settings::get('enabled_networks', '1,2,3,4'))));
        $plans = [];
        if (Settings::bool('data_enabled', true) && Settings::bool('guest_browse', true) && $networks) {
            $in = implode(',', array_fill(0, count($networks), '?'));
            $stmt = $pdo->prepare("SELECT * FROM data_plans WHERE active = 1 AND network_id IN ($in) ORDER BY featured DESC, CASE WHEN provider_plan_id = '265' THEN 0 ELSE 1 END, retail_price_kobo ASC LIMIT 8");
            $stmt->execute($networks);
            $plans = $stmt->fetchAll();
        }
        $launchPlan = null;
        $s = $pdo->prepare('SELECT * FROM data_plans WHERE provider_plan_id = ? AND active = 1');
        $s->execute([(string) Settings::get('launch_plan_id', '265')]);
        $launchPlan = $s->fetch() ?: null;
        $lastSync = CatalogueService::lastSuccessfulSync();
        $this->render('home', [
            'title' => 'Buy data in seconds',
            'plans' => $plans,
            'launchPlan' => $launchPlan,
            'lastSync' => $lastSync,
            'networkNames' => [1 => 'MTN', 2 => 'Airtel', 3 => 'Glo', 4 => '9mobile'],
            'whatsappChannelUrl' => Settings::whatsappChannelUrl(),
            'whatsappChannelLabel' => Settings::whatsappChannelLabel(),
        ]);
    }
}
