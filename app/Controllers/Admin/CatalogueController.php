<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Services\CatalogueService;
use App\Services\PricingService;
use App\Support\Audit;
use App\Support\Settings;

final class CatalogueController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $q = Request::str('q');
        $network = Request::int('network');
        $sql = 'SELECT * FROM data_plans WHERE 1=1';
        $params = [];
        if ($q !== '') {
            $sql .= ' AND (plan_name LIKE ? OR plan_type LIKE ? OR provider_plan_id LIKE ? OR allowance LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($network > 0) {
            $sql .= ' AND network_id = ?';
            $params[] = $network;
        }
        $sql .= ' ORDER BY featured DESC, CASE WHEN provider_plan_id = ? THEN 0 ELSE 1 END, network_id ASC, CAST(provider_plan_id AS INTEGER) ASC LIMIT 400';
        $params[] = (string) Settings::get('launch_plan_id', '265');
        $s = $pdo->prepare($sql);
        $s->execute($params);
        $logs = $pdo->query('SELECT * FROM catalogue_sync_logs ORDER BY id DESC LIMIT 10')->fetchAll();
        $this->render('admin/catalogue', [
            'title' => 'Data catalogue',
            'plans' => $s->fetchAll(),
            'logs' => $logs,
            'q' => $q,
            'network' => $network,
            'lastSync' => CatalogueService::lastSync(),
            'launchPlanId' => (string) Settings::get('launch_plan_id', '265'),
            'providerMode' => Settings::get('provider_mode', 'live'),
            'providerPriceSource' => Settings::get('provider_price_source', 'api_price'),
        ], 'layouts/admin');
    }

    public function sync(): void
    {
        $result = CatalogueService::sync();
        Audit::log(Auth::id(), 'catalogue.sync', 'catalogue', '', null, ['ok' => $result['ok'], 'count' => $result['count'], 'message' => $result['message']]);
        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);
        $this->redirect('/admin/catalogue');
    }

    public function toggle(string $id): void
    {
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM data_plans WHERE id = ?');
        $s->execute([(int) $id]);
        $plan = $s->fetch();
        if (!$plan) $this->notFound('Plan not found.');
        $new = (int) $plan['active'] === 1 ? 0 : 1;
        $pdo->prepare('UPDATE data_plans SET active = ?, updated_at = ? WHERE id = ?')->execute([$new, Database::now(), (int) $plan['id']]);
        Audit::log(Auth::id(), 'catalogue.toggle', 'data_plan', (string) $plan['id'], ['active' => (int) $plan['active']], ['active' => $new]);
        $this->flash('success', 'Plan ' . ($new ? 'enabled' : 'disabled') . '.');
        $this->redirect('/admin/catalogue');
    }

    public function updatePricing(string $id): void
    {
        try {
            PricingService::updatePlanPricing(
                Auth::id(),
                (int) $id,
                Request::post('markup_percent') !== null ? (string) Request::post('markup_percent') : null,
                Request::post('fixed_price') !== null ? (string) Request::post('fixed_price') : null
            );
            $this->flash('success', 'Plan pricing updated.');
        } catch (\Throwable $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->redirect('/admin/catalogue');
    }
}
