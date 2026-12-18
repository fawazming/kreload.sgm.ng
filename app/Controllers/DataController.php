<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Session;
use App\Services\CatalogueService;
use App\Services\OrderService;
use App\Services\WalletService;
use App\Support\Settings;

final class DataController extends Controller
{
    public function index(): void
    {
        if (!Settings::bool('data_enabled', true)) {
            $this->render('customer/data_unavailable', ['title' => 'Buy data', 'message' => 'Data purchases are temporarily unavailable. Please check back shortly.']);
            return;
        }
        if (!Auth::check() && !Settings::bool('guest_browse', true)) {
            Auth::requireAuth();
        }
        $pdo = Database::pdo();
        $networks = array_map('intval', array_filter(explode(',', (string) Settings::get('enabled_networks', '1,2,3,4'))));
        $names = [1 => 'MTN', 2 => 'Airtel', 3 => 'Glo', 4 => '9mobile'];
        $networks = array_values(array_filter($networks, fn($n) => isset($names[$n])));
        $selected = Request::int('network', 1);
        if (!in_array($selected, $networks, true)) $selected = $networks[0] ?? 1;
        $category = Request::str('category');
        $categories = [];
        if ($networks) {
            $catStmt = $pdo->prepare("SELECT DISTINCT category FROM data_plans WHERE active = 1 AND network_id = ? AND TRIM(category) <> '' ORDER BY category COLLATE NOCASE");
            $catStmt->execute([$selected]);
            $categories = array_map('strval', $catStmt->fetchAll(\PDO::FETCH_COLUMN));
        }
        if ($category !== '' && !in_array($category, $categories, true)) $category = '';
        $plans = [];
        if ($networks) {
            $sql = 'SELECT * FROM data_plans WHERE active = 1 AND network_id = ?';
            $params = [$selected];
            if ($category !== '') {
                $sql .= ' AND category = ?';
                $params[] = $category;
            }
            $sql .= " ORDER BY featured DESC, CASE WHEN provider_plan_id = '265' THEN 0 ELSE 1 END, retail_price_kobo ASC, CAST(provider_plan_id AS INTEGER) ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $plans = $stmt->fetchAll();
        }
        $launch = $pdo->prepare('SELECT * FROM data_plans WHERE provider_plan_id = ? AND active = 1');
        $launch->execute([(string) Settings::get('launch_plan_id', '265')]);
        $launchPlan = $launch->fetch() ?: null;
        $wallet = Auth::check() ? WalletService::ensureWallet(Auth::id()) : null;
        $this->render('customer/buy_data', [
            'title' => 'Buy data',
            'networks' => $networks,
            'networkNames' => $names,
            'selectedNetwork' => $selected,
            'category' => $category,
            'selectedCategory' => $category,
            'categories' => $categories,
            'plans' => $plans,
            'launchPlan' => $launchPlan,
            'wallet' => $wallet,
            'lastSync' => CatalogueService::lastSuccessfulSync(),
            'phone' => Auth::user()['phone'] ?? '',
        ]);
    }

    public function confirm(): void
    {
        $planId = Request::str('plan_id');
        $phone = Request::str('phone');
        $validated = OrderService::validatePurchase($planId, $phone);
        if (!$validated['ok']) {
            $this->flash('error', $validated['message']);
            $this->redirect('/buy-data');
        }
        $key = bin2hex(random_bytes(20));
        Session::put('pending_purchase', ['key' => $key, 'plan_id' => $planId, 'phone' => $validated['recipient']]);
        $plan = $validated['plan'];
        $balance = WalletService::balanceKobo(Auth::id());
        $this->render('customer/confirm_data', [
            'title' => 'Confirm purchase',
            'plan' => $plan,
            'recipient' => $validated['recipient'],
            'key' => $key,
            'balanceKobo' => $balance,
            'sufficient' => $balance >= (int) $plan['retail_price_kobo'],
        ]);
    }

    public function purchase(): void
    {
        $pending = Session::get('pending_purchase');
        $postedKey = Request::str('idempotency_key');
        if (!is_array($pending) || empty($pending['key']) || !hash_equals((string) $pending['key'], $postedKey)) {
            $this->flash('error', 'Purchase session expired or already submitted. Please try again.');
            $this->redirect('/buy-data');
        }
        $result = OrderService::createOrder(Auth::id(), (string) $pending['plan_id'], (string) $pending['phone'], $postedKey);
        if (!$result['ok'] || !$result['order']) {
            Session::forget('pending_purchase');
            $this->flash('error', $result['message']);
            $this->redirect('/buy-data');
        }
        Session::forget('pending_purchase');
        $order = $result['order'];
        $type = match ($order['status']) {
            'successful' => 'success',
            'failed', 'reversed' => 'error',
            default => 'warning',
        };
        $this->flash($type, $result['message']);
        $this->redirect('/orders/' . (int) $order['id']);
    }
}
