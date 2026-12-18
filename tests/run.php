<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Money;
use App\Core\View;
use App\Services\CatalogueService;
use App\Services\NotificationService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\PricingService;
use App\Services\Provider\GladTidingsProvider;
use App\Services\Provider\ProviderResult;
use App\Services\ServerIpService;
use App\Services\WalletService;
use App\Support\Audit;
use App\Support\Settings;

$GLOBALS['tests'] = ['pass' => 0, 'fail' => 0, 'failures' => []];

function test(string $name, callable $fn): void
{
    try {
        $fn();
        $GLOBALS['tests']['pass']++;
        echo "  ✓ {$name}\n";
    } catch (Throwable $e) {
        $GLOBALS['tests']['fail']++;
        $GLOBALS['tests']['failures'][] = [$name, $e->getMessage()];
        echo "  ✗ {$name}\n    → " . $e->getMessage() . "\n";
    }
}

function assert_true(bool $cond, string $msg = 'Expected true'): void
{
    if (!$cond) throw new RuntimeException($msg);
}

function assert_same(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg ?: 'Values differ') . ' — expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function assert_throws(callable $fn, string $msg = 'Expected exception'): void
{
    try { $fn(); } catch (Throwable) { return; }
    throw new RuntimeException($msg);
}

function makeUser(string $email, string $role = 'customer', int $balanceKobo = 0): array
{
    $pdo = Database::pdo();
    $now = Database::now();
    $ins = $pdo->prepare('INSERT INTO users (name, email, phone, password_hash, role, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $ins->execute([ucfirst(strtok($email, '@')), $email, '08031234567', password_hash('SecretPass123!', PASSWORD_DEFAULT), $role, 'active', $now, $now]);
    $id = (int) $pdo->lastInsertId();
    WalletService::ensureWallet($id);
    if ($balanceKobo > 0) {
        WalletService::credit($id, $balanceKobo, 'test_funding', 'testfund:' . $id . ':' . uniqid('', true), 'Test funding');
    }
    return ['id' => $id, 'email' => $email, 'role' => $role];
}

function makeTransport(array &$calls, callable $handler): callable
{
    return static function (string $method, string $url, array $headers, ?string $payload, int $timeout) use (&$calls, $handler): array {
        $calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'payload' => $payload, 'timeout' => $timeout];
        return $handler($method, $url, $headers, $payload);
    };
}

echo "Khaleefah Reload automated test suite\n";

Database::migrate();
CatalogueService::seedLaunchPlan();
Settings::resetCache();
Settings::set('provider_mode', 'mock');
Settings::set('global_markup_percent', '10');

echo "\n[1] Authentication, CSRF and security\n";

test('password_hash / password_verify work and reject wrong password', function () {
    $hash = password_hash('StrongPass!234', PASSWORD_DEFAULT);
    assert_true(str_starts_with($hash, '$2y$') || str_starts_with($hash, '$argon'), 'Expected modern password hash');
    assert_true(password_verify('StrongPass!234', $hash), 'Correct password should verify');
    assert_true(!password_verify('wrong-password', $hash), 'Wrong password must fail');
});

test('email uniqueness is enforced by the database', function () {
    makeUser('dupe@example.test');
    assert_throws(function () {
        $pdo = Database::pdo();
        $pdo->prepare('INSERT INTO users (name, email, phone, password_hash, role, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute(['Other', 'dupe@example.test', '08030000000', password_hash('x', PASSWORD_DEFAULT), 'customer', 'active', Database::now(), Database::now()]);
    }, 'Duplicate email should throw');
});

test('CSRF token validation rejects missing or mismatched tokens', function () {
    $_SESSION = ['_csrf' => str_repeat('a', 64)];
    assert_true(Csrf::validate($_SESSION['_csrf']), 'Matching token accepted');
    assert_true(!Csrf::validate('wrong'), 'Wrong token rejected');
    assert_true(!Csrf::validate(null), 'Missing token rejected');
    unset($_SESSION['_csrf']);
    assert_true(!Csrf::validate('anything'), 'Missing session token rejected');
});

test('admin role check is based on stored role, not UI state', function () {
    $admin = makeUser('admin-test@example.test', 'admin');
    $customer = makeUser('customer-role@example.test', 'customer');
    $_SESSION = ['user_id' => $admin['id']];
    // Auth caches the user for the request; reset by launching a fresh process-like check via reflection.
    $ref = new ReflectionProperty(Auth::class, 'user');
    $ref->setAccessible(true);
    $ref->setValue(null, null);
    assert_true(Auth::isAdmin(), 'Admin should pass isAdmin');
    $ref->setValue(null, null);
    $_SESSION['user_id'] = $customer['id'];
    assert_true(!Auth::isAdmin(), 'Customer must not pass isAdmin');
    $ref->setValue(null, null);
    unset($_SESSION['user_id']);
});

test('sensitive data is redacted from logger context', function () {
    $clean = Logger::sanitize(['Authorization' => 'Token abc', 'api_key' => 'pgsk_x', 'password' => 'secret', 'nested' => ['bot_token' => '123:abc', 'ok' => 'visible']]);
    assert_same('[REDACTED]', $clean['Authorization']);
    assert_same('[REDACTED]', $clean['api_key']);
    assert_same('[REDACTED]', $clean['password']);
    assert_same('[REDACTED]', $clean['nested']['bot_token']);
    assert_same('visible', $clean['nested']['ok']);
});

echo "\n[2] Pricing, catalogue and launch plan MTN 10GB (ID 265)\n";

test('launch plan 265 is seeded, active, featured and priced correctly', function () {
    $plan = OrderService::findPlan('265');
    assert_true($plan !== null, 'Plan 265 must exist');
    assert_same('265', $plan['provider_plan_id']);
    assert_same(1, (int) $plan['active']);
    assert_same(1, (int) $plan['featured']);
    assert_same('MTN', $plan['network_name']);
    assert_true(str_contains(strtoupper($plan['plan_name']), '10GB'), 'Plan 265 should be 10GB');
    assert_true((int) $plan['provider_price_kobo'] > 0, 'Provider cost must be present');
    assert_same(Money::addPercent((int) $plan['provider_price_kobo'], 10), (int) $plan['retail_price_kobo'], 'Default 10% markup');
});

test('global network and per-plan markups follow precedence', function () {
    $p = Database::pdo();
    $plan = OrderService::findPlan('265');
    $base = (int) $plan['provider_price_kobo'];
    Settings::set('global_markup_percent', '12.5');
    PricingService::recalculateAll();
    assert_same(Money::addPercent($base, 12.5), (int) OrderService::findPlan('265')['retail_price_kobo'], 'Global markup');
    PricingService::setNetworkPercent(0, 1, '20');
    assert_same(Money::addPercent($base, 20), (int) OrderService::findPlan('265')['retail_price_kobo'], 'Network markup overrides global');
    PricingService::updatePlanPricing(0, (int) $plan['id'], '7.5', '');
    assert_same(Money::addPercent($base, 7.5), (int) OrderService::findPlan('265')['retail_price_kobo'], 'Plan markup overrides network');
    PricingService::updatePlanPricing(0, (int) $plan['id'], '7.5', '350.25');
    assert_same(35025, (int) OrderService::findPlan('265')['retail_price_kobo'], 'Fixed price overrides all');
    // Restore launch defaults for later tests.
    PricingService::updatePlanPricing(0, (int) $plan['id'], '', '');
    PricingService::setNetworkPercent(0, 1, '');
    PricingService::setGlobalPercent(0, '15');
    assert_same(Money::addPercent($base, 15), (int) OrderService::findPlan('265')['retail_price_kobo'], 'Back to global after clearing all overrides');
    PricingService::setGlobalPercent(0, '10');
});

test('money helpers use integer kobo and reject invalid amounts', function () {
    assert_same(123456, Money::toKobo('1,234.56'));
    assert_same(null, Money::toKobo('-5'));
    assert_same(null, Money::toKobo('12.345'));
    assert_same('₦1,234.56', Money::format(123456));
    assert_same(27500, Money::addPercent(25000, 10));
});

echo "\n[3] Wallet ledger, orders, idempotency and refunds\n";

$customer = makeUser('buyer@example.test', 'customer', 100000);

test('manual wallet credit creates immutable ledger and audit records', function () use ($customer) {
    $before = WalletService::balanceKobo($customer['id']);
    $entry = WalletService::credit($customer['id'], 5000, 'admin_credit', 'admin:test:' . uniqid('', true), 'Admin adjustment test', 'admin', 1);
    assert_same($before + 5000, WalletService::balanceKobo($customer['id']));
    assert_same($before + 5000, (int) $entry['balance_after_kobo']);
    Audit::log(1, 'wallet.credit.test', 'user', (string) $customer['id'], ['balance' => $before], ['balance' => $before + 5000]);
    assert_throws(function () use ($entry) {
        Database::pdo()->prepare('UPDATE wallet_ledger SET amount_kobo = 1 WHERE id = ?')->execute([(int) $entry['id']]);
    }, 'Ledger entries must be immutable');
    assert_throws(function () {
        Database::pdo()->prepare('DELETE FROM admin_audit_logs WHERE action = ?')->execute(['wallet.credit.test']);
    }, 'Audit logs must be immutable');
});

test('insufficient balance prevents order creation and provider call', function () {
    $poor = makeUser('poor@example.test', 'customer', 5000);
    $ordersBefore = (int) Database::pdo()->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    $res = OrderService::createOrder($poor['id'], '265', '08031234567', 'key-insufficient-' . bin2hex(random_bytes(8)));
    assert_true(!$res['ok'], 'Purchase should fail');
    assert_true(str_contains($res['message'], 'Insufficient'), 'Message should mention insufficient balance');
    assert_same($ordersBefore, (int) Database::pdo()->query('SELECT COUNT(*) FROM orders')->fetchColumn());
    assert_same(5000, WalletService::balanceKobo($poor['id']), 'Balance untouched');
});

test('invalid phone and disabled plan are rejected', function () use ($customer) {
    $res = OrderService::createOrder($customer['id'], '265', '12345', 'key-badphone-' . bin2hex(random_bytes(8)));
    assert_true(!$res['ok']);
    $res2 = OrderService::createOrder($customer['id'], '999999', '08031234567', 'key-noplan-' . bin2hex(random_bytes(8)));
    assert_true(!$res2['ok']);
});

$balanceBeforeSuccess = WalletService::balanceKobo($customer['id']);
$price265 = (int) OrderService::findPlan('265')['retail_price_kobo'];
$successOrder = null;

test('successful purchase debits exactly once and marks order successful', function () use ($customer, $price265, &$successOrder, &$balanceBeforeSuccess) {
    Settings::set('mock_outcome', 'successful');
    $res = OrderService::createOrder($customer['id'], '265', '08031234567', 'key-success-' . bin2hex(random_bytes(10)));
    assert_true($res['ok'], $res['message']);
    $successOrder = $res['order'];
    assert_same('successful', $successOrder['status']);
    assert_same($price265, (int) $successOrder['amount_kobo']);
    assert_same($balanceBeforeSuccess - $price265, WalletService::balanceKobo($customer['id']));
    assert_true(!empty($successOrder['provider_reference']), 'Provider reference saved');
    $ledger = Database::pdo()->prepare('SELECT COUNT(*) FROM wallet_ledger WHERE order_id = ?');
    $ledger->execute([(int) $successOrder['id']]);
    assert_same(1, (int) $ledger->fetchColumn(), 'Exactly one ledger entry (debit) for successful order');
});

test('duplicate browser submission does not double debit or create second order', function () use ($customer, &$successOrder) {
    $balance = WalletService::balanceKobo($customer['id']);
    $ordersBefore = (int) Database::pdo()->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    $res = OrderService::createOrder($customer['id'], '265', '08031234567', $successOrder['idempotency_key']);
    assert_true($res['ok'] && $res['duplicate'], 'Duplicate should return existing order');
    assert_same((int) $successOrder['id'], (int) $res['order']['id']);
    assert_same($balance, WalletService::balanceKobo($customer['id']), 'Wallet unchanged on duplicate');
    assert_same($ordersBefore, (int) Database::pdo()->query('SELECT COUNT(*) FROM orders')->fetchColumn());
});

test('provider failure refunds exactly once and stops further refunds', function () use ($customer) {
    Settings::set('mock_outcome', 'failed');
    $balanceBefore = WalletService::balanceKobo($customer['id']);
    $res = OrderService::createOrder($customer['id'], '265', '08098765432', 'key-fail-' . bin2hex(random_bytes(10)));
    assert_true($res['ok'], 'Order should be created even though provider fails (then refunded)');
    $order = $res['order'];
    assert_same('failed', $order['status']);
    assert_true($order['refunded_at'] !== null, 'Order marked refunded');
    assert_same($balanceBefore, WalletService::balanceKobo($customer['id']), 'Full refund restores balance');
    $ref = 'refund:' . $order['merchant_ref'];
    assert_true(WalletService::findByReference($ref) !== null, 'Refund ledger entry exists');
    // Applying another failure result must not duplicate the refund.
    OrderService::applyProviderResult((int) $order['id'], new ProviderResult(false, 'failed', $order['provider_reference'], 'Duplicate failure', 'failed'), 'again');
    assert_same($balanceBefore, WalletService::balanceKobo($customer['id']), 'No duplicate refund');
    $refunds = Database::pdo()->prepare("SELECT COUNT(*) FROM wallet_ledger WHERE reference = ?");
    $refunds->execute([$ref]);
    assert_same(1, (int) $refunds->fetchColumn());
});

test('pending provider response does not refund; requery success updates without another debit', function () use ($customer, $price265) {
    Settings::set('mock_outcome', 'pending');
    $balanceBefore = WalletService::balanceKobo($customer['id']);
    $res = OrderService::createOrder($customer['id'], '265', '08011112222', 'key-pending-' . bin2hex(random_bytes(10)));
    $order = $res['order'];
    assert_same('pending', $order['status']);
    assert_same($balanceBefore - $price265, WalletService::balanceKobo($customer['id']), 'Debited, not refunded');
    assert_true($order['refunded_at'] === null, 'Pending order must not be refunded');

    Settings::set('mock_requery_status', 'successful');
    $re = OrderService::requeryOrder((int) $order['id']);
    assert_same('successful', $re['order']['status']);
    assert_same($balanceBefore - $price265, WalletService::balanceKobo($customer['id']), 'No second debit or credit on requery success');
    assert_same(1, (int) $re['order']['requery_count']);
    // Repeated requery on successful order is a no-op.
    $re2 = OrderService::requeryOrder((int) $order['id']);
    assert_same('successful', $re2['order']['status']);
    assert_same(1, (int) $re2['order']['requery_count']);
    Settings::set('mock_outcome', 'successful');
});

test('unknown/timeout outcome is refunded only after requery confirms failure', function () use ($customer, $price265) {
    Settings::set('mock_outcome', 'unknown');
    $balanceBefore = WalletService::balanceKobo($customer['id']);
    $res = OrderService::createOrder($customer['id'], '265', '08033334444', 'key-unknown-' . bin2hex(random_bytes(10)));
    $order = $res['order'];
    assert_same('unknown', $order['status']);
    assert_same($balanceBefore - $price265, WalletService::balanceKobo($customer['id']), 'No refund while uncertain');
    Settings::set('mock_requery_status', 'failed');
    $re = OrderService::requeryOrder((int) $order['id']);
    assert_same('failed', $re['order']['status']);
    assert_true($re['order']['refunded_at'] !== null);
    assert_same($balanceBefore, WalletService::balanceKobo($customer['id']), 'Refunded after confirmed failure');
    OrderService::applyProviderResult((int) $order['id'], new ProviderResult(false, 'failed', $order['provider_reference'], 'Dup', 'failed'), 'dup');
    assert_same($balanceBefore, WalletService::balanceKobo($customer['id']), 'Exactly one refund');
    Settings::set('mock_requery_status', 'successful');
    Settings::set('mock_outcome', 'successful');
});

test('successful orders are never downgraded by a casual refresh', function () use ($customer, &$successOrder) {
    $balance = WalletService::balanceKobo($customer['id']);
    $res = OrderService::applyProviderResult((int) $successOrder['id'], new ProviderResult(false, 'failed', $successOrder['provider_reference'], 'Late failure', 'failed', [], 500), 'refresh');
    assert_same('successful', $res['status'], 'Successful order must stay successful');
    assert_same($balance, WalletService::balanceKobo($customer['id']));
});

test('purchase validation uses server-side catalogue price and recipient normalization', function () {
    $v = OrderService::validatePurchase('265', '+234 803 123 4567');
    assert_true($v['ok']);
    assert_same('08031234567', $v['recipient']);
    assert_same((int) OrderService::findPlan('265')['retail_price_kobo'], (int) $v['plan']['retail_price_kobo']);
});

echo "\n[4] GladTidings provider adapter (mocked HTTP)\n";

test('purchase sends documented method, URL, auth header and payload', function () {
    $calls = [];
    $transport = makeTransport($calls, function ($method, $url, $headers, $payload) {
        return ['raw' => json_encode([
            'id' => 102914237, 'ident' => 'DataABC123', 'network' => 1, 'Status' => 'successful',
            'plan' => 265, 'plan_name' => '10GB', 'plan_amount' => '300.0', 'client_ip' => '197.0.0.1',
            'api_response' => 'Dear Customer, 10GB shared successfully',
        ]), 'http' => 201, 'error' => '', 'errno' => 0];
    });
    $provider = new GladTidingsProvider(['gladtidings_base_url' => 'https://www.gladtidingsdata.com', 'gladtidings_api_token' => 'SECRET_TOKEN_XYZ', 'provider_mode' => 'live', 'gladtidings_auth_scheme' => 'token'], $transport);
    $res = $provider->purchaseData(['network' => 1, 'mobile_number' => '08031234567', 'plan' => '265', 'customer_ref' => 'KRTEST1']);
    assert_true($res->success);
    assert_same('successful', $res->status);
    assert_same('DataABC123', $res->providerReference);
    assert_same(1, count($calls), 'Provider must be called once (no blind retry)');
    assert_same('POST', $calls[0]['method']);
    assert_same('https://www.gladtidingsdata.com/api/data/', $calls[0]['url']);
    assert_true(in_array('Authorization: Token SECRET_TOKEN_XYZ', $calls[0]['headers'], true), 'Token auth header expected');
    assert_true(in_array('Content-Type: application/json', $calls[0]['headers'], true));
    $body = json_decode((string) $calls[0]['payload'], true);
    assert_same(1, $body['network']);
    assert_same('08031234567', $body['mobile_number']);
    assert_same(265, $body['plan']);
    assert_true(!isset($res->data['client_ip']), 'client_ip should be removed from stored data');
    assert_true(!str_contains(json_encode($res->toArray()), 'SECRET_TOKEN_XYZ'), 'Token must not leak into result data');
});

test('plan listing calls public /api/services/ without auth header', function () {
    $calls = [];
    $transport = makeTransport($calls, fn() => ['raw' => json_encode(['data_plans' => [['name' => 'MTN', 'items' => [['id' => 265, 'dataplan_id' => '265', 'network' => 1, 'plan' => '10GB']]]]]), 'http' => 200, 'error' => '', 'errno' => 0]);
    $provider = new GladTidingsProvider(['gladtidings_base_url' => 'https://www.gladtidingsdata.com', 'provider_mode' => 'live', 'gladtidings_api_token' => 'SECRET'], $transport);
    $res = $provider->getDataPlans();
    assert_true($res->success);
    assert_same('GET', $calls[0]['method']);
    assert_same('https://www.gladtidingsdata.com/api/services/', $calls[0]['url']);
    foreach ($calls[0]['headers'] as $h) assert_true(!str_starts_with($h, 'Authorization:'), 'Public plans endpoint should not send token');
});

test('timeout after submission is treated as uncertain (unknown), not failed, with a single call', function () {
    $calls = [];
    $transport = makeTransport($calls, fn() => ['raw' => false, 'http' => 0, 'error' => 'Operation timed out', 'errno' => 28]);
    $provider = new GladTidingsProvider(['gladtidings_base_url' => 'https://www.gladtidingsdata.com', 'gladtidings_api_token' => 'T', 'provider_mode' => 'live'], $transport);
    $res = $provider->purchaseData(['network' => 1, 'mobile_number' => '08031234567', 'plan' => '265']);
    assert_same('unknown', $res->status);
    assert_true(!$res->success);
    assert_same(1, count($calls), 'Never auto-retry ambiguous purchases');
    assert_true(!str_contains($res->message, 'T'), 'No token leak');
});

test('malformed JSON and non-2xx responses are handled safely', function () {
    $calls = []; $calls2 = []; $calls3 = [];
    $transport = makeTransport($calls, fn() => ['raw' => '<html>Bad Gateway</html>', 'http' => 200, 'error' => '', 'errno' => 0]);
    $provider = new GladTidingsProvider(['gladtidings_base_url' => 'https://www.gladtidingsdata.com', 'gladtidings_api_token' => 'T', 'provider_mode' => 'live'], $transport);
    $res = $provider->purchaseData(['network' => 1, 'mobile_number' => '08031234567', 'plan' => '265']);
    assert_true(!$res->success);
    assert_same('failed', $res->status);
    assert_true(str_contains($res->message, 'unexpected'));

    $transport2 = makeTransport($calls2, fn() => ['raw' => json_encode(['message' => 'Invalid plan']), 'http' => 400, 'error' => '', 'errno' => 0]);
    $provider2 = new GladTidingsProvider(['gladtidings_base_url' => 'https://www.gladtidingsdata.com', 'gladtidings_api_token' => 'T', 'provider_mode' => 'live'], $transport2);
    $res2 = $provider2->purchaseData(['network' => 1, 'mobile_number' => '08031234567', 'plan' => '265']);
    assert_same('failed', $res2->status);
    assert_true(str_contains($res2->message, 'Invalid plan'));

    $transport3 = makeTransport($calls3, fn() => ['raw' => json_encode(['message' => 'Server error']), 'http' => 500, 'error' => '', 'errno' => 0]);
    $provider3 = new GladTidingsProvider(['gladtidings_base_url' => 'https://www.gladtidingsdata.com', 'gladtidings_api_token' => 'T', 'provider_mode' => 'live'], $transport3);
    $res3 = $provider3->purchaseData(['network' => 1, 'mobile_number' => '08031234567', 'plan' => '265']);
    assert_same('unknown', $res3->status, '5xx after submission should be uncertain');
});

test('provider status mapping covers documented statuses', function () {
    assert_same('successful', GladTidingsProvider::mapStatus('successful'));
    assert_same('successful', GladTidingsProvider::mapStatus('Success'));
    assert_same('pending', GladTidingsProvider::mapStatus('pending'));
    assert_same('pending', GladTidingsProvider::mapStatus('processing'));
    assert_same('failed', GladTidingsProvider::mapStatus('failed'));
    assert_same('reversed', GladTidingsProvider::mapStatus('refunded'));
    assert_same('unknown', GladTidingsProvider::mapStatus('weird-status'));
    assert_same('unknown', GladTidingsProvider::mapStatus(null));
});

test('requery uses documented GET /api/data/requery/{ident} path', function () {
    $calls = [];
    $transport = makeTransport($calls, fn() => ['raw' => json_encode(['ident' => 'DataXYZ', 'Status' => 'successful']), 'http' => 200, 'error' => '', 'errno' => 0]);
    $provider = new GladTidingsProvider(['gladtidings_base_url' => 'https://www.gladtidingsdata.com', 'gladtidings_api_token' => 'T', 'provider_mode' => 'live'], $transport);
    $res = $provider->getTransactionStatus('DataXYZ');
    assert_true($res->success);
    assert_same('successful', $res->status);
    assert_same('GET', $calls[0]['method']);
    assert_same('https://www.gladtidingsdata.com/api/data/requery/DataXYZ', $calls[0]['url']);
});

echo "\n[5] Airtime recharge (discounts, orders, refunds, provider)\n";

test('airtime quote defaults to ₦1 off — pay ₦999 for a ₦1,000 recharge', function () {
    $q = PricingService::airtimeQuote(100000, 1);
    assert_same(100000, $q['face_value_kobo']);
    assert_same(100, $q['discount_kobo']);
    assert_same(99900, $q['charge_kobo']);
    assert_same('₦1 off', $q['discount_label']);
    assert_same(97000, $q['provider_cost_kobo'], 'MTN provider cost estimate at 97%');
    assert_same(2900, $q['margin_kobo']);
    $glo = PricingService::airtimeQuote(100000, 2);
    assert_same(99900, $glo['charge_kobo'], 'Discount is flat across networks');
    assert_same(90000, $glo['provider_cost_kobo'], 'GLO provider cost estimate at 90%');
});

test('airtime discount, limits and networks are customizable by admin settings', function () {
    $base = [
        'airtime_enabled' => '1',
        'airtime_min_naira' => '50',
        'airtime_max_naira' => '50000',
        'airtime_default_naira' => '100',
        'airtime_networks' => ['1', '2', '3', '6'],
    ];
    PricingService::saveAirtimeSettings(0, array_merge($base, ['airtime_discount_type' => 'percent', 'airtime_discount_value' => '1']));
    $q = PricingService::airtimeQuote(100000, 1);
    assert_same(1000, $q['discount_kobo'], '1% of ₦1,000 = ₦10');
    assert_same(99000, $q['charge_kobo']);
    assert_same('1% off', $q['discount_label']);

    PricingService::saveAirtimeSettings(0, array_merge($base, ['airtime_discount_type' => 'flat', 'airtime_discount_value' => '25']));
    assert_same(97500, PricingService::airtimeQuote(100000, 1)['charge_kobo']);
    assert_same('₦25 off', PricingService::airtimeDiscountLabel());

    PricingService::saveAirtimeSettings(0, array_merge($base, ['airtime_discount_type' => 'flat', 'airtime_discount_value' => '1', 'airtime_networks' => ['1', '3']]));
    assert_same([1, 3], PricingService::enabledAirtimeNetworks());
    assert_true(!OrderService::validateAirtimePurchase(2, '100', '08031234567')['ok'], 'Disabled network must reject');
    assert_true(!OrderService::validateAirtimePurchase(1, '40', '08031234567')['ok'], 'Below minimum must reject');

    assert_throws(function () use ($base) {
        PricingService::saveAirtimeSettings(0, array_merge($base, ['airtime_discount_type' => 'percent', 'airtime_discount_value' => '150']));
    }, 'Percent above 100 must fail');

    // Restore launch defaults for later tests.
    PricingService::saveAirtimeSettings(0, array_merge($base, ['airtime_discount_type' => 'flat', 'airtime_discount_value' => '1']));
    assert_same(99900, PricingService::airtimeQuote(100000, 1)['charge_kobo']);
    assert_same([1, 2, 3, 6], PricingService::enabledAirtimeNetworks());
});

test('airtime validation rejects bad input and insufficient balance leaves wallet untouched', function () {
    $poor = makeUser('airtime-poor@example.test', 'customer', 5000);
    $v = OrderService::validateAirtimePurchase(1, '1000', '08031234567');
    assert_true($v['ok'], (string) ($v['message'] ?? ''));
    assert_same('08031234567', $v['recipient']);
    assert_same(100000, $v['face_value_kobo']);
    assert_same(99900, $v['charge_kobo']);
    assert_true(!OrderService::validateAirtimePurchase(1, '100.50', '08031234567')['ok'], 'Fractional Naira rejected');
    assert_true(!OrderService::validateAirtimePurchase(1, '100', '12345')['ok'], 'Invalid phone rejected');
    assert_true(!OrderService::validateAirtimePurchase(4, '100', '08031234567')['ok'], 'Unknown network rejected');
    $ordersBefore = (int) Database::pdo()->query("SELECT COUNT(*) FROM orders WHERE service = 'airtime'")->fetchColumn();
    $res = OrderService::createAirtimeOrder($poor['id'], 1, '1000', '08031234567', 'airtime-poor-' . bin2hex(random_bytes(8)));
    assert_true(!$res['ok'], 'Should fail on insufficient funds');
    assert_true(str_contains($res['message'], 'Insufficient'));
    assert_same(5000, WalletService::balanceKobo($poor['id']));
    assert_same($ordersBefore, (int) Database::pdo()->query("SELECT COUNT(*) FROM orders WHERE service = 'airtime'")->fetchColumn());
});

test('successful airtime recharge debits discounted price once and is idempotent', function () {
    Settings::set('mock_outcome', 'successful');
    $user = makeUser('airtime-ok@example.test', 'customer', 200000);
    $key = 'airtime-ok-' . bin2hex(random_bytes(10));
    $res = OrderService::createAirtimeOrder($user['id'], 1, '1000', '08031234567', $key);
    assert_true($res['ok'], $res['message']);
    $order = $res['order'];
    assert_same('airtime', $order['service']);
    assert_same('successful', $order['status']);
    assert_same(99900, (int) $order['amount_kobo']);
    assert_same(100000, (int) $order['face_value_kobo']);
    assert_same(97000, (int) $order['provider_cost_kobo']);
    assert_true(str_starts_with($order['merchant_ref'], 'KA'));
    assert_true(!empty($order['provider_reference']), 'Airtime provider reference saved');
    assert_same(100100, WalletService::balanceKobo($user['id']), 'Charged ₦999 from ₦2,000');
    $ledger = Database::pdo()->prepare('SELECT COUNT(*) FROM wallet_ledger WHERE order_id = ?');
    $ledger->execute([(int) $order['id']]);
    assert_same(1, (int) $ledger->fetchColumn(), 'Exactly one debit ledger entry');

    $dup = OrderService::createAirtimeOrder($user['id'], 1, '1000', '08031234567', $key);
    assert_true($dup['ok'] && $dup['duplicate'], 'Duplicate submit returns existing recharge');
    assert_same((int) $order['id'], (int) $dup['order']['id']);
    assert_same(100100, WalletService::balanceKobo($user['id']), 'Duplicate must not debit again');
});

test('failed airtime recharge refunds charged amount exactly once', function () {
    Settings::set('mock_outcome', 'failed');
    $user = makeUser('airtime-fail@example.test', 'customer', 50000);
    $before = WalletService::balanceKobo($user['id']);
    $res = OrderService::createAirtimeOrder($user['id'], 1, '100', '08098765432', 'airtime-fail-' . bin2hex(random_bytes(8)));
    assert_true($res['ok'], $res['message']);
    $order = $res['order'];
    assert_same('failed', $order['status']);
    assert_same(9900, (int) $order['amount_kobo'], '₦100 face minus ₦1 discount = ₦99');
    assert_true($order['refunded_at'] !== null);
    assert_same($before, WalletService::balanceKobo($user['id']), 'Full discounted charge refunded');
    assert_true(WalletService::findByReference('refund:' . $order['merchant_ref']) !== null);
    OrderService::applyProviderResult((int) $order['id'], new ProviderResult(false, 'failed', $order['provider_reference'], 'Duplicate failure', 'failed'), 'dup');
    assert_same($before, WalletService::balanceKobo($user['id']), 'No duplicate refund');
    Settings::set('mock_outcome', 'successful');
});

test('pending airtime recharge is requeried and success does not debit again', function () {
    Settings::set('mock_outcome', 'pending');
    $user = makeUser('airtime-pending@example.test', 'customer', 100000);
    $res = OrderService::createAirtimeOrder($user['id'], 1, '100', '08011112222', 'airtime-pend-' . bin2hex(random_bytes(8)));
    $order = $res['order'];
    assert_same('pending', $order['status']);
    assert_same(90100, WalletService::balanceKobo($user['id']), 'Charged ₦99, pending not refunded');
    assert_true($order['refunded_at'] === null);
    Settings::set('mock_requery_status', 'successful');
    $re = OrderService::requeryOrder((int) $order['id']);
    assert_same('successful', $re['order']['status']);
    assert_same(90100, WalletService::balanceKobo($user['id']), 'No second debit or credit on requery success');
    assert_same(1, (int) $re['order']['requery_count']);
    Settings::set('mock_outcome', 'successful');
    Settings::set('mock_requery_status', 'successful');
});

test('airtime provider sends documented /api/topup/ payload and requeries by id', function () {
    $calls = [];
    $transport = makeTransport($calls, function ($method, $url) {
        if ($method === 'POST') {
            return ['raw' => json_encode([
                'id' => 2743293, 'airtime_type' => 'VTU', 'ident' => '3d69b12345', 'network' => 2,
                'paid_amount' => '93.5', 'mobile_number' => '08031234567', 'amount' => '100',
                'plan_amount' => '100', 'client_ip' => '197.210.53.44', 'plan_network' => 'GLO',
                'api_response' => 'You have topped up 100.00 NGN', 'Status' => 'successful',
            ]), 'http' => 201, 'error' => '', 'errno' => 0];
        }
        return ['raw' => json_encode([
            'id' => 2743293, 'ident' => '3d69b12345', 'network' => 2, 'Status' => 'successful',
            'client_ip' => '197.210.53.44', 'plan_network' => 'GLO',
        ]), 'http' => 200, 'error' => '', 'errno' => 0];
    });
    $provider = new GladTidingsProvider([
        'gladtidings_base_url' => 'https://www.gladtidingsdata.com',
        'gladtidings_api_token' => 'SECRET_TOKEN_AIRTIME',
        'provider_mode' => 'live',
        'gladtidings_auth_scheme' => 'token',
    ], $transport);
    $res = $provider->purchaseAirtime(['network' => 2, 'amount_kobo' => 10000, 'mobile_number' => '08031234567', 'customer_ref' => 'KATEST']);
    assert_true($res->success, $res->message);
    assert_same('successful', $res->status);
    assert_same('2743293', $res->providerReference, 'Airtime reference is numeric top-up id');
    assert_same(1, count($calls), 'Single provider call (no blind retry)');
    assert_same('POST', $calls[0]['method']);
    assert_same('https://www.gladtidingsdata.com/api/topup/', $calls[0]['url']);
    assert_true(in_array('Authorization: Token SECRET_TOKEN_AIRTIME', $calls[0]['headers'], true), 'Token auth header expected');
    assert_true(in_array('Content-Type: application/json', $calls[0]['headers'], true));
    $body = json_decode((string) $calls[0]['payload'], true);
    assert_same(2, $body['network']);
    assert_same(100, $body['amount'], 'Amount sent in Naira, not kobo');
    assert_same('08031234567', $body['mobile_number']);
    assert_same(true, $body['Ported_number']);
    assert_same('VTU', $body['airtime_type']);
    assert_true(!isset($res->data['client_ip']), 'client_ip stripped');
    assert_true(!str_contains(json_encode($res->toArray()), 'SECRET_TOKEN_AIRTIME'), 'Token must not leak');

    $status = $provider->getAirtimeStatus('2743293');
    assert_true($status->success);
    assert_same('successful', $status->status);
    assert_same(2, count($calls));
    assert_same('GET', $calls[1]['method']);
    assert_same('https://www.gladtidingsdata.com/api/topup/2743293', $calls[1]['url']);
});

test('airtime timeout after submission is uncertain (unknown), not failed, with a single call', function () {
    $calls = [];
    $transport = makeTransport($calls, fn() => ['raw' => false, 'http' => 0, 'error' => 'Operation timed out', 'errno' => 28]);
    $provider = new GladTidingsProvider([
        'gladtidings_base_url' => 'https://www.gladtidingsdata.com',
        'gladtidings_api_token' => 'T',
        'provider_mode' => 'live',
    ], $transport);
    $res = $provider->purchaseAirtime(['network' => 1, 'amount_kobo' => 10000, 'mobile_number' => '08031234567']);
    assert_same('unknown', $res->status);
    assert_true(!$res->success);
    assert_same(1, count($calls), 'Never auto-retry ambiguous airtime purchases');
});

echo "\n[6] Server outbound IP detection (admin dashboard)\n";

test('server outbound IP requires agreement of at least two IP checkers', function () {
    $ok = ServerIpService::resolveObservations([
        'api.ipify.org' => '102.88.110.45',
        'ifconfig.me' => "102.88.110.45\n",
        'icanhazip.com' => '203.0.113.10',
    ]);
    assert_true($ok['confirmed']);
    assert_same('102.88.110.45', $ok['ip']);
    assert_same(2, $ok['sources']);

    $disagree = ServerIpService::resolveObservations([
        'api.ipify.org' => '102.88.110.45',
        'ifconfig.me' => '203.0.113.10',
        'icanhazip.com' => 'not-an-ip',
    ]);
    assert_true(!$disagree['confirmed'], 'Single source without agreement is not confirmed');
    assert_same('', $disagree['ip']);
    assert_same(1, $disagree['sources']);
    assert_same('102.88.110.45', $disagree['candidate']);

    $none = ServerIpService::resolveObservations(['a' => 'Invalid', 'b' => '', 'c' => '999.1.1.1']);
    assert_true(!$none['confirmed']);
    assert_same('', $none['ip']);
    assert_same(0, $none['sources']);
});

test('server outbound IP is confirmed, cached and preserves last confirmed IP on failed refresh', function () {
    $reset = [
        'server_public_ip' => '',
        'server_public_ip_checked_at' => '',
        'server_public_ip_sources' => '0',
        'server_public_ip_last_attempt_at' => '',
        'server_public_ip_last_error' => '',
    ];
    Settings::setMany($reset);

    $calls = 0;
    $first = ServerIpService::current(true, function () use (&$calls) {
        $calls++;
        return ['api.ipify.org' => '102.88.110.45', 'ifconfig.me' => '102.88.110.45', 'icanhazip.com' => '102.88.110.45'];
    });
    assert_same(1, $calls);
    assert_true($first['confirmed']);
    assert_same('102.88.110.45', $first['ip']);
    assert_same(3, $first['sources']);
    assert_same('', $first['error']);
    assert_true($first['checked_at'] !== '');
    assert_same('102.88.110.45', (string) Settings::get('server_public_ip'));

    $cached = ServerIpService::current(false, function () use (&$calls) {
        $calls++;
        return ['api.ipify.org' => '203.0.113.1', 'ifconfig.me' => '203.0.113.1'];
    });
    assert_same(1, $calls, 'Cached IP is reused within the TTL');
    assert_true($cached['confirmed']);
    assert_same('102.88.110.45', $cached['ip']);
    assert_same('', $cached['error']);

    $stale = ServerIpService::current(true, fn() => ['api.ipify.org' => '203.0.113.1', 'ifconfig.me' => '203.0.113.2', 'icanhazip.com' => '']);
    assert_true($stale['confirmed'], 'Last confirmed IP stays visible but flagged');
    assert_same('102.88.110.45', $stale['ip']);
    assert_true(str_contains($stale['error'], 'did not confirm'));
    assert_same('102.88.110.45', (string) Settings::get('server_public_ip'));

    Settings::setMany($reset);
});

test('server outbound IP does not store an unconfirmed bogus address', function () {
    $reset = [
        'server_public_ip' => '',
        'server_public_ip_checked_at' => '',
        'server_public_ip_sources' => '0',
        'server_public_ip_last_attempt_at' => '',
        'server_public_ip_last_error' => '',
    ];
    Settings::setMany($reset);

    $none = ServerIpService::current(true, fn() => ['a' => 'not-an-ip', 'b' => '', 'c' => '999.403.1.1']);
    assert_true(!$none['confirmed']);
    assert_same('', $none['ip']);
    assert_same('', $none['checked_at']);
    assert_true(str_contains($none['error'], 'No IP checker'));
    assert_same('', (string) Settings::get('server_public_ip'));

    $single = ServerIpService::current(true, fn() => ['a' => '102.88.110.45', 'b' => '', 'c' => '']);
    assert_true(!$single['confirmed'], 'One source alone is not confirmed');
    assert_same('', $single['ip']);
    assert_true(str_contains($single['error'], 'did not confirm'));
    assert_same('', (string) Settings::get('server_public_ip'));

    Settings::setMany($reset);
});

echo "\n[7] Rivo payment gateway (mocked HTTP)\n";

Settings::set('rivo_enabled', '1');
Settings::set('rivo_api_key', 'pgsk_test_abc.secret');
Settings::set('rivo_base_url', 'https://rivo.rayyantech.com.ng/');
Settings::set('telegram_enabled', '0');
$rivoBase = ['rivo_enabled' => '1', 'rivo_api_key' => 'pgsk_test_abc.secret', 'rivo_base_url' => 'https://rivo.rayyantech.com.ng/'];

test('Rivo create sends X-API-KEY and Naira amount, then reuses pending session', function () use ($rivoBase) {
    $calls = [];
    $transport = makeTransport($calls, function ($method, $url) {
        if (str_ends_with($url, '/api/v1/payment/create')) {
            return ['raw' => json_encode(['status' => true, 'reference' => 'PGWTEST0001', 'amount' => 1000, 'payable_amount' => 1000.37, 'authorization_url' => 'https://gateway.example/pay/PGWTEST0001', 'redirect_url' => 'http://test.local/payments/rivo/callback']), 'http' => 200, 'error' => '', 'errno' => 0];
        }
        return ['raw' => '{}', 'http' => 404, 'error' => '', 'errno' => 0];
    });
    $svc = new PaymentService($rivoBase, $transport);
    $user = makeUser('rivo-user@example.test');
    $res = $svc->startFunding($user['id'], 100000); // ₦1,000 = 100000 kobo
    assert_true($res['ok'], $res['message']);
    assert_same('PGWTEST0001', $res['payment']['reference']);
    assert_same('pending', $res['payment']['status']);
    assert_same(1, count($calls));
    assert_same('POST', $calls[0]['method']);
    assert_same('https://rivo.rayyantech.com.ng/api/v1/payment/create', $calls[0]['url']);
    assert_true(in_array('X-API-KEY: pgsk_test_abc.secret', $calls[0]['headers'], true), 'Exact API key header expected');
    assert_true(in_array('Content-Type: application/json', $calls[0]['headers'], true));
    $body = json_decode((string) $calls[0]['payload'], true);
    assert_true(abs((float) $body['amount'] - 1000.0) < 0.0001, 'Amount must be in Naira, not kobo');
    assert_same('rivo-user@example.test', $body['email']);
    assert_same('http://test.local/payments/rivo/callback', $body['redirect_url']);
    assert_true(strlen($body['idempotency_key']) === 64, 'Deterministic idempotency key expected');

    $res2 = $svc->startFunding($user['id'], 100000);
    assert_true($res2['ok']);
    assert_same(1, count($calls), 'Reusable pending session should not create another Rivo session');
    assert_true(!empty($res2['reused']));
});

test('Rivo verify PENDING does not credit wallet', function () use ($rivoBase) {
    $user = makeUser('rivo-pending@example.test');
    $calls = [];
    $transport = makeTransport($calls, function ($method, $url, $headers, $payload) {
        if (str_contains($url, '/payment/create')) {
            return ['raw' => json_encode(['status' => true, 'reference' => 'PGWPEND0001', 'amount' => 500, 'payable_amount' => 500.2, 'authorization_url' => 'https://gateway.example/pay/PGWPEND0001']), 'http' => 200, 'error' => '', 'errno' => 0];
        }
        if (str_contains($url, '/payment/verify')) {
            return ['raw' => json_encode(['status' => 'PENDING', 'reference' => 'PGWPEND0001', 'amount' => 500]), 'http' => 200, 'error' => '', 'errno' => 0];
        }
        return ['raw' => '{}', 'http' => 404, 'error' => '', 'errno' => 0];
    });
    $svc = new PaymentService($rivoBase, $transport);
    $start = $svc->startFunding($user['id'], 50000);
    assert_true($start['ok']);
    $v = $svc->verify('PGWPEND0001', $user['id']);
    assert_true($v['ok'] && !$v['verified']);
    assert_same('pending', $v['status']);
    assert_same(0, WalletService::balanceKobo($user['id']), 'PENDING must not grant wallet credit');
    $verifyCall = null;
    foreach ($calls as $c) if (str_contains($c['url'], '/payment/verify')) $verifyCall = $c;
    assert_true($verifyCall !== null);
    $body = json_decode((string) $verifyCall['payload'], true);
    assert_same('PGWPEND0001', $body['reference']);
});

test('Rivo verify SUCCESS credits exactly once and is idempotent', function () use ($rivoBase) {
    $user = makeUser('rivo-success@example.test');
    $calls = [];
    $transport = makeTransport($calls, function ($method, $url) {
        if (str_contains($url, '/payment/create')) {
            return ['raw' => json_encode(['status' => true, 'reference' => 'PGWOK0001', 'amount' => 2000, 'payable_amount' => 2000.5, 'authorization_url' => 'https://gateway.example/pay/PGWOK0001']), 'http' => 200, 'error' => '', 'errno' => 0];
        }
        if (str_contains($url, '/payment/verify')) {
            return ['raw' => json_encode(['status' => 'SUCCESS', 'reference' => 'PGWOK0001', 'amount' => 2000, 'paid_amount' => 2000.5, 'email' => 'rivo-success@example.test']), 'http' => 200, 'error' => '', 'errno' => 0];
        }
        return ['raw' => '{}', 'http' => 404, 'error' => '', 'errno' => 0];
    });
    $svc = new PaymentService($rivoBase, $transport);
    $start = $svc->startFunding($user['id'], 200000);
    assert_true($start['ok']);
    $v = $svc->verify('PGWOK0001', $user['id']);
    assert_true($v['ok'] && $v['verified']);
    assert_same('successful', $v['payment']['status']);
    assert_same(200000, WalletService::balanceKobo($user['id']));
    assert_true(WalletService::findByReference('rivo:PGWOK0001') !== null);
    $before = WalletService::balanceKobo($user['id']);
    $v2 = $svc->verify('PGWOK0001', $user['id']);
    assert_true($v2['verified']);
    assert_same($before, WalletService::balanceKobo($user['id']), 'Second verify must not double-credit');
    // Other users cannot verify someone else's payment.
    $other = makeUser('rivo-other@example.test');
    $forbidden = $svc->verify('PGWOK0001', $other['id']);
    assert_true(!$forbidden['ok']);
    assert_same('forbidden', $forbidden['status']);
});

test('Rivo amount mismatch and EXPIRED never credit wallet', function () use ($rivoBase) {
    $user = makeUser('rivo-mismatch@example.test');
    $calls = []; $calls2 = [];
    $transport = makeTransport($calls, function ($method, $url) {
        if (str_contains($url, '/payment/create')) {
            return ['raw' => json_encode(['status' => true, 'reference' => 'PGWMIS0001', 'amount' => 5000, 'payable_amount' => 5000.4, 'authorization_url' => 'https://gateway.example/pay/PGWMIS0001']), 'http' => 200, 'error' => '', 'errno' => 0];
        }
        if (str_contains($url, '/payment/verify')) {
            return ['raw' => json_encode(['status' => 'SUCCESS', 'reference' => 'PGWMIS0001', 'amount' => 1000, 'paid_amount' => 1000.2]), 'http' => 200, 'error' => '', 'errno' => 0];
        }
        return ['raw' => '{}', 'http' => 404, 'error' => '', 'errno' => 0];
    });
    $svc = new PaymentService($rivoBase, $transport);
    $start = $svc->startFunding($user['id'], 500000);
    assert_true($start['ok']);
    $v = $svc->verify('PGWMIS0001', $user['id']);
    assert_true(!$v['ok'] && !$v['verified']);
    assert_same('amount_mismatch', $v['status']);
    assert_same(0, WalletService::balanceKobo($user['id']), 'Mismatched amount must not credit');

    $transport2 = makeTransport($calls2, function ($method, $url) {
        if (str_contains($url, '/payment/create')) {
            return ['raw' => json_encode(['status' => true, 'reference' => 'PGWEXP0001', 'amount' => 3000, 'payable_amount' => 3000.3, 'authorization_url' => 'https://gateway.example/pay/PGWEXP0001']), 'http' => 200, 'error' => '', 'errno' => 0];
        }
        if (str_contains($url, '/payment/verify')) {
            return ['raw' => json_encode(['status' => 'EXPIRED', 'reference' => 'PGWEXP0001', 'amount' => 3000]), 'http' => 200, 'error' => '', 'errno' => 0];
        }
        return ['raw' => '{}', 'http' => 404, 'error' => '', 'errno' => 0];
    });
    $svc2 = new PaymentService($rivoBase, $transport2);
    $start2 = $svc2->startFunding($user['id'], 300000);
    assert_true($start2['ok']);
    $v2 = $svc2->verify('PGWEXP0001', $user['id']);
    assert_same('expired', $v2['status']);
    assert_true(!$v2['verified']);
    assert_same(0, WalletService::balanceKobo($user['id']));
});

test('Rivo invalid key / provider error is surfaced without granting credit', function () use ($rivoBase) {
    $calls = [];
    $transport = makeTransport($calls, fn() => ['raw' => json_encode(['message' => 'Invalid API key']), 'http' => 401, 'error' => '', 'errno' => 0]);
    $svc = new PaymentService($rivoBase, $transport);
    $res = $svc->testConnection();
    assert_true(!$res['ok']);
    assert_true(str_contains($res['message'], 'rejected') || str_contains($res['message'], 'Invalid'));
    $user = makeUser('rivo-err@example.test');
    $start = $svc->startFunding($user['id'], 50000);
    assert_true(!$start['ok']);
    assert_true(str_contains($start['message'], 'Invalid API key'));
    $callsGet = [];
    $transportOk = makeTransport($callsGet, fn() => ['raw' => json_encode(['status' => true, 'currency' => 'NGN', 'total_received' => 0, 'accounts' => []]), 'http' => 200, 'error' => '', 'errno' => 0]);
    $svcOk = new PaymentService($rivoBase, $transportOk);
    $okRes = $svcOk->testConnection();
    assert_true($okRes['ok']);
    assert_same('GET', $callsGet[0]['method']);
    assert_same('https://rivo.rayyantech.com.ng/api/v1/balance', $callsGet[0]['url']);
});

test('Telegram notifications only send when enabled and stay harmless when disabled', function () {
    Settings::set('telegram_enabled', '0');
    assert_true(!NotificationService::notify('order_successful', 'test'));
    Settings::set('telegram_enabled', '1');
    Settings::set('telegram_bot_token', '');
    Settings::set('telegram_chat_id', '');
    assert_true(!NotificationService::notify('wallet_funded', 'test'));
    assert_true(!NotificationService::shouldSend('wallet_funded'));
    Settings::set('telegram_enabled', '0');
});

echo "\n[8] Reconcile summary\n";

test('reconcile runs safely and returns summary', function () {
    $summary = OrderService::reconcile();
    assert_true(isset($summary['checked'], $summary['succeeded'], $summary['failed'], $summary['still_pending']));
    assert_true($summary['checked'] >= 0);
});

echo "\n[9] Dashboard marquee, WhatsApp channel and data catalogue management\n";

test('dashboard marquee and WhatsApp channel settings are configurable and validated', function () {
    Settings::set('dashboard_marquee_enabled', '0');
    Settings::set('dashboard_marquee_text', 'Weekend promo');
    assert_same('', Settings::dashboardMarqueeText(), 'Disabled marquee returns blank');
    Settings::set('dashboard_marquee_enabled', '1');
    assert_same('Weekend promo', Settings::dashboardMarqueeText());

    assert_same('', Settings::validateWhatsappChannelUrl(''));
    assert_same('https://whatsapp.com/channel/ABC123', Settings::validateWhatsappChannelUrl(' https://whatsapp.com/channel/ABC123 '));
    assert_same('https://chat.whatsapp.com/InviteXYZ', Settings::validateWhatsappChannelUrl('https://chat.whatsapp.com/InviteXYZ'));
    assert_same('https://wa.me/2348012345678', Settings::validateWhatsappChannelUrl('https://wa.me/2348012345678'));
    foreach ([
        'http://whatsapp.com/channel/ABC123',
        'https://evil.example/channel/ABC123',
        'https://whatsapp.com.evil.example/ABC123',
        'https://wa.me.evil.example/2348012345678',
        'javascript:alert(1)',
    ] as $badUrl) {
        assert_throws(fn() => Settings::validateWhatsappChannelUrl($badUrl), 'Rejected invalid URL: ' . $badUrl);
    }

    Settings::set('whatsapp_channel_url', 'https://whatsapp.com/channel/PromoChannel');
    Settings::set('whatsapp_channel_label', 'Join our channel');
    assert_same('https://whatsapp.com/channel/PromoChannel', Settings::whatsappChannelUrl());
    assert_same('Join our channel', Settings::whatsappChannelLabel());
    Settings::set('whatsapp_channel_url', 'https://evil.example/channel/bad');
    assert_same('', Settings::whatsappChannelUrl(), 'Invalid stored URL fails safe');
    Settings::set('whatsapp_channel_label', '');
    assert_same('Join our WhatsApp channel', Settings::whatsappChannelLabel());

    Settings::setMany([
        'dashboard_marquee_enabled' => '0',
        'dashboard_marquee_text' => '',
        'whatsapp_channel_url' => '',
        'whatsapp_channel_label' => 'Join our WhatsApp channel',
    ]);
});

test('dashboard marquee and WhatsApp channel button render accessibly and safely', function () {
    $renderUser = makeUser('dashboard-view@example.test', 'customer');
    $_SESSION = ['user_id' => $renderUser['id']];
    $authProp = new ReflectionProperty(Auth::class, 'user');
    $authProp->setAccessible(true);
    $authProp->setValue(null, null);
    $baseData = [
        'title' => 'Dashboard',
        'wallet' => ['balance_kobo' => 12345],
        'balanceKobo' => 12345,
        'recentOrders' => [],
        'recentLedger' => [],
        'stats' => [],
        'featuredPlans' => [],
        'airtimeEnabled' => false,
        'airtimeNetworks' => [],
        'phone' => '',
    ];
    try {
        $html = View::render('pages/customer/dashboard', $baseData + [
            'marqueeText' => 'Weekend promo: <b>₦1 off</b>',
            'whatsappChannelUrl' => 'https://whatsapp.com/channel/ABC123',
            'whatsappChannelLabel' => 'Join our WhatsApp channel',
        ], null);
        assert_true(str_contains($html, 'class="marquee-alert"'), 'Enabled marquee renders');
        assert_true(str_contains($html, 'role="region"'), 'Marquee is an accessible region');
        assert_true(str_contains($html, 'aria-label="Announcement"'));
        assert_true(str_contains($html, 'Weekend promo: &lt;b&gt;₦1 off&lt;/b&gt;'), 'Marquee text is escaped');
        assert_true(!str_contains($html, '<b>₦1 off</b>'), 'Raw HTML in marquee text is never emitted');
        assert_true(str_contains($html, 'class="btn btn-whatsapp"'), 'WhatsApp channel button renders');
        assert_true(str_contains($html, 'href="https://whatsapp.com/channel/ABC123"'));
        assert_true(str_contains($html, 'target="_blank" rel="noopener noreferrer"'));
        assert_true(str_contains($html, 'Join our WhatsApp channel'));
        assert_true(!str_contains($html, 'GladTidings'), 'Customer dashboard has no provider branding');

        $hidden = View::render('pages/customer/dashboard', $baseData + [
            'marqueeText' => '',
            'whatsappChannelUrl' => '',
            'whatsappChannelLabel' => 'Join our WhatsApp channel',
        ], null);
        assert_true(!str_contains($hidden, 'marquee-alert'), 'Blank/disabled marquee is hidden');
        assert_true(!str_contains($hidden, 'btn-whatsapp'), 'Blank WhatsApp URL hides the button');

        $home = View::render('pages/home', [
            'title' => 'Buy data in seconds',
            'plans' => [],
            'launchPlan' => null,
            'lastSync' => null,
            'networkNames' => [1 => 'MTN', 2 => 'Airtel', 3 => 'Glo', 4 => '9mobile'],
            'whatsappChannelUrl' => 'https://chat.whatsapp.com/CommunityRoom',
            'whatsappChannelLabel' => 'Join our WhatsApp channel',
        ], null);
        assert_true(str_contains($home, 'class="btn btn-whatsapp"'), 'Home page shows the WhatsApp channel button');
        assert_true(str_contains($home, 'href="https://chat.whatsapp.com/CommunityRoom"'));
    } finally {
        $authProp->setValue(null, null);
        $_SESSION = [];
    }
});

test('plan categories infer, normalize and preserve launch plan category', function () {
    assert_same('Awoof', CatalogueService::inferCategory('MTN AWOOF', '1 Day', 'MTN 10GB'));
    assert_same('Weekly', CatalogueService::inferCategory('VTU', '7 Days'));
    assert_same('Weekly', CatalogueService::inferCategory('VTU', '1 Week'));
    assert_same('Monthly', CatalogueService::inferCategory('Gifting', '30 Days'));
    assert_same('Monthly', CatalogueService::inferCategory('', '1 Month'));
    assert_same('Daily', CatalogueService::inferCategory('VTU', '1 Day'));
    assert_same('General', CatalogueService::inferCategory('SME', ''));
    assert_same('VIP Night', CatalogueService::normalizeCategory('  <b>VIP</b>   Night  '));
    assert_same('General', CatalogueService::normalizeCategory('   '));
    assert_same(60, strlen(CatalogueService::normalizeCategory(str_repeat('A', 80))));

    $launch = OrderService::findPlan('265');
    assert_true($launch !== null);
    assert_same('Awoof', $launch['category'], 'Launch plan seeded with Awoof category');
    $cats = CatalogueService::categories();
    foreach (['Daily', 'Weekly', 'Monthly', 'Awoof', 'General'] as $defaultCategory) {
        assert_true(in_array($defaultCategory, $cats, true), 'Missing default category ' . $defaultCategory);
    }
});

test('comma-separated plan codes parse, dedupe and reject invalid tokens', function () {
    $parsed = CatalogueService::parsePlanIds(' 901, 902,901 , ABC-1 ,  bad!id, , ');
    assert_same(['901', '902', 'ABC-1'], $parsed['ids']);
    assert_same(['bad!id'], $parsed['invalid']);

    $empty = CatalogueService::parsePlanIds(' ,, ');
    assert_same([], $empty['ids']);
    assert_same([], $empty['invalid']);
});

test('selective plan upload imports only matching comma-separated provider IDs', function () {
    $catalogue = ['data_plans' => [[
        'name' => 'MTN',
        'items' => [
            ['id' => 901, 'dataplan_id' => '901', 'network' => 1, 'plan_type' => 'VTU', 'plan_network' => 'MTN', 'month_validate' => '1 Day', 'plan' => '1GB', 'plan_amount' => '300', 'api_price' => '200'],
            ['id' => 902, 'dataplan_id' => '902', 'network' => 1, 'plan_type' => 'VTU', 'plan_network' => 'MTN', 'month_validate' => '7 Days', 'plan' => '2GB', 'plan_amount' => '400', 'api_price' => '300'],
            ['id' => 903, 'dataplan_id' => '903', 'network' => 1, 'plan_type' => 'VTU', 'plan_network' => 'MTN', 'month_validate' => '30 Days', 'plan' => '5GB', 'plan_amount' => '900', 'api_price' => '700'],
        ],
    ]]];
    $calls = [];
    $transport = makeTransport($calls, fn() => ['raw' => json_encode($catalogue), 'http' => 200, 'error' => '', 'errno' => 0]);
    $provider = new GladTidingsProvider([
        'gladtidings_base_url' => 'https://www.gladtidingsdata.com',
        'gladtidings_api_token' => 'T',
        'provider_mode' => 'live',
    ], $transport);
    $findPlan = static function (string $providerPlanId): ?array {
        $stmt = Database::pdo()->prepare('SELECT * FROM data_plans WHERE provider_plan_id = ?');
        $stmt->execute([$providerPlanId]);
        return $stmt->fetch() ?: null;
    };

    $res = CatalogueService::importPlanIds('901, 902, 999, 901', $provider, 'Weekend');
    assert_true($res['ok'], $res['message']);
    assert_same(2, $res['count']);
    assert_same(['901', '902'], $res['imported']);
    assert_same(['999'], $res['missing']);
    assert_same(1, count($calls), 'Provider catalogue loaded once for the upload');
    $p901 = $findPlan('901');
    $p902 = $findPlan('902');
    assert_true($p901 !== null && $p902 !== null);
    assert_true($findPlan('903') === null, 'Unrequested provider plans are not imported');
    assert_same('Weekend', $p901['category']);
    assert_same('Weekend', $p902['category']);

    $refresh = CatalogueService::importPlanIds('902', $provider);
    assert_true($refresh['ok'], $refresh['message']);
    assert_same(['902'], $refresh['imported']);
    assert_same('Weekend', $findPlan('902')['category'], 'Re-import preserves an admin-assigned category');
    assert_true($findPlan('903') === null, 'Selective refresh leaves other plans untouched');

    $bad = CatalogueService::importPlanIds('901, bad!id', $provider);
    assert_true(!$bad['ok'], 'Invalid plan code list should be rejected');
    assert_same(2, count($calls), 'Invalid input is rejected before calling the provider');
});

test('bulk categorisation and deletion affect only selected plans', function () {
    $idOf = static function (string $providerPlanId): int {
        $stmt = Database::pdo()->prepare('SELECT id FROM data_plans WHERE provider_plan_id = ?');
        $stmt->execute([$providerPlanId]);
        return (int) $stmt->fetchColumn();
    };
    $categoryOf = static function (int $id): string {
        $stmt = Database::pdo()->prepare('SELECT category FROM data_plans WHERE id = ?');
        $stmt->execute([$id]);
        return (string) $stmt->fetchColumn();
    };
    $id901 = $idOf('901');
    $id902 = $idOf('902');
    assert_true($id901 > 0 && $id902 > 0);

    $updated = CatalogueService::categorizePlans([$id901, $id902, $id901, 0, -4], 'Night Bundles');
    assert_same(2, $updated, 'Each selected plan updated once');
    assert_same('Night Bundles', $categoryOf($id901));
    assert_same('Night Bundles', $categoryOf($id902));

    $deleted = CatalogueService::deletePlans([$id901, $id901, 0, -7]);
    assert_same(1, $deleted, 'Only selected existing rows deleted');
    assert_same(0, $idOf('901'));
    assert_same($id902, $idOf('902'), 'Unselected plan remains');
    assert_true(OrderService::findPlan('265') !== null, 'Launch plan remains after bulk delete');
});

test('admin catalogue and storefront views expose category, bulk, upload and channel controls', function () {
    $adminHtml = View::render('pages/admin/catalogue', [
        'title' => 'Data catalogue',
        'plans' => [[
            'id' => 10, 'provider_plan_id' => '901', 'network_id' => 1, 'network_name' => 'MTN',
            'plan_type' => 'VTU', 'plan_name' => 'MTN 1GB — VTU', 'allowance' => '1GB', 'validity' => '1 Day',
            'provider_price_kobo' => 20000, 'retail_price_kobo' => 22000, 'markup_percent' => null,
            'fixed_price_kobo' => null, 'active' => 1, 'featured' => 0, 'category' => 'Daily',
        ]],
        'logs' => [],
        'q' => '',
        'network' => 0,
        'category' => '',
        'categories' => ['Daily', 'Weekly', 'General'],
        'lastSync' => null,
        'launchPlanId' => '265',
        'providerMode' => 'mock',
        'providerPriceSource' => 'api_price',
    ], null);
    assert_true(str_contains($adminHtml, '/admin/catalogue/import'), 'Upload form action exists');
    assert_true(str_contains($adminHtml, 'name="plan_ids"'), 'Comma-separated plan IDs field exists');
    assert_true(str_contains($adminHtml, 'id="catalogue-bulk-form"'), 'Bulk form exists');
    assert_true(str_contains($adminHtml, 'name="bulk_action" value="delete"'), 'Bulk delete submit exists');
    assert_true(str_contains($adminHtml, 'name="bulk_action" value="categorize"'), 'Bulk category submit exists');
    assert_true(str_contains($adminHtml, 'data-confirm="Delete selected plans'), 'Bulk delete asks for confirmation');
    assert_true(str_contains($adminHtml, 'id="category" name="category"'), 'Category filter exists');
    assert_true(str_contains($adminHtml, 'data-select-all="catalogue-plans"'));
    assert_true(str_contains($adminHtml, '/admin/catalogue/10/category'), 'Per-plan category form exists');
    assert_true(str_contains($adminHtml, 'name="plan_ids[]" value="10" form="catalogue-bulk-form"'), 'Row checkbox is linked to bulk form');

    $storeHtml = View::render('pages/customer/buy_data', [
        'title' => 'Buy data',
        'networks' => [1],
        'networkNames' => [1 => 'MTN'],
        'selectedNetwork' => 1,
        'selectedCategory' => 'Daily',
        'categories' => ['Daily', 'Weekly'],
        'plans' => [[
            'id' => 1, 'provider_plan_id' => '901', 'network_id' => 1, 'network_name' => 'MTN',
            'plan_type' => 'VTU', 'plan_name' => 'MTN 1GB — VTU', 'allowance' => '1GB', 'validity' => '1 Day',
            'retail_price_kobo' => 50000, 'featured' => 0, 'category' => 'Daily', 'active' => 1,
        ]],
        'launchPlan' => null,
        'wallet' => null,
        'lastSync' => null,
        'phone' => '',
    ], null);
    assert_true(str_contains($storeHtml, 'class="network-tabs category-tabs"'), 'Storefront category tabs exist');
    assert_true(str_contains($storeHtml, '/buy-data?network=1&amp;category=Daily'), 'Category filter links preserve network');
    assert_true(str_contains($storeHtml, 'All plans'));
    assert_true(str_contains($storeHtml, '<span class="pill">Daily</span>'), 'Plan category is shown on storefront cards');
});

// Cleanup temporary database
try { Database::reset(); } catch (Throwable) {}
gc_collect_cycles();
foreach ([$GLOBALS['TEST_DB'], $GLOBALS['TEST_DB'] . '-wal', $GLOBALS['TEST_DB'] . '-shm'] as $f) {
    if (is_file($f)) @unlink($f);
}

echo "\nSummary: {$GLOBALS['tests']['pass']} passed, {$GLOBALS['tests']['fail']} failed.\n";
if ($GLOBALS['tests']['fail'] > 0) {
    foreach ($GLOBALS['tests']['failures'] as [$n, $m]) echo " - {$n}: {$m}\n";
    exit(1);
}
exit(0);
