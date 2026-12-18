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
        $category = Request::str('category');
        $sql = 'SELECT * FROM data_plans WHERE 1=1';
        $params = [];
        if ($q !== '') {
            $sql .= ' AND (plan_name LIKE ? OR plan_type LIKE ? OR provider_plan_id LIKE ? OR allowance LIKE ? OR category LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($network > 0) {
            $sql .= ' AND network_id = ?';
            $params[] = $network;
        }
        if ($category !== '') {
            $sql .= ' AND category = ?';
            $params[] = $category;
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
            'category' => $category,
            'categories' => CatalogueService::categories(),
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

    /** Import or refresh only the comma-separated provider plan codes/IDs entered by the admin. */
    public function import(): void
    {
        $raw = Request::str('plan_ids');
        $category = Request::str('category');
        $result = CatalogueService::importPlanIds($raw, null, $category !== '' ? $category : null);
        Audit::log(Auth::id(), 'catalogue.import', 'catalogue', '', ['category' => $category], [
            'ok' => $result['ok'],
            'count' => $result['count'],
            'imported' => $result['imported'] ?? [],
            'missing' => $result['missing'] ?? [],
            'message' => $result['message'],
        ]);
        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);
        $this->redirect('/admin/catalogue');
    }

    /** Bulk delete or categorise selected local catalogue rows. */
    public function bulk(): void
    {
        $action = (string) Request::post('bulk_action', '');
        $ids = $this->selectedPlanIds();
        if (!in_array($action, ['delete', 'categorize'], true)) {
            $this->flash('error', 'Choose a valid bulk action.');
            $this->redirect('/admin/catalogue');
        }
        if (!$ids) {
            $this->flash('error', 'Select at least one plan first.');
            $this->redirect('/admin/catalogue');
        }
        try {
            $beforePlans = $this->selectedPlans($ids);
            if ($action === 'delete') {
                $deleted = CatalogueService::deletePlans($ids);
                Audit::log(Auth::id(), 'catalogue.bulk_delete', 'catalogue', '', ['plans' => $beforePlans], ['ids' => $ids, 'deleted' => $deleted]);
                $this->flash('success', "Deleted {$deleted} plan(s) from the local catalogue. Historical orders were not affected.");
            } else {
                $category = CatalogueService::normalizeCategory(Request::str('category'));
                $updated = CatalogueService::categorizePlans($ids, $category);
                Audit::log(Auth::id(), 'catalogue.bulk_categorize', 'catalogue', '', ['plans' => $beforePlans], ['ids' => $ids, 'category' => $category, 'updated' => $updated]);
                $this->flash('success', "Assigned {$updated} plan(s) to {$category}.");
            }
        } catch (\Throwable $e) {
            $this->flash('error', $e->getMessage());
        }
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

    public function updateCategory(string $id): void
    {
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM data_plans WHERE id = ?');
        $s->execute([(int) $id]);
        $plan = $s->fetch();
        if (!$plan) $this->notFound('Plan not found.');
        $category = CatalogueService::normalizeCategory(Request::str('category'));
        $updated = CatalogueService::categorizePlans([(int) $plan['id']], $category);
        Audit::log(Auth::id(), 'catalogue.category', 'data_plan', (string) $plan['id'], ['category' => $plan['category'] ?? ''], ['category' => $category]);
        $this->flash('success', $updated ? "Plan category updated to {$category}." : 'No category change was needed.');
        $this->redirect('/admin/catalogue');
    }

    /** @return array<int,int> */
    private function selectedPlanIds(): array
    {
        $raw = Request::post('plan_ids', []);
        if (!is_array($raw)) return [];
        $ids = [];
        foreach ($raw as $value) {
            if (is_scalar($value) && (int) $value > 0) $ids[(int) $value] = (int) $value;
        }
        return array_values($ids);
    }

    /** @param array<int,int> $ids @return array<int,array<string,mixed>> */
    private function selectedPlans(array $ids): array
    {
        if (!$ids) return [];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::pdo()->prepare("SELECT id, provider_plan_id, network_name, plan_name, category FROM data_plans WHERE id IN ($placeholders) ORDER BY id");
        $stmt->execute($ids);
        return $stmt->fetchAll();
    }
}
