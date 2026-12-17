<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Money;
use App\Core\Request;
use App\Core\Session;
use App\Services\OrderService;
use App\Services\PricingService;
use App\Services\WalletService;
use App\Support\Settings;

final class AirtimeController extends Controller
{
    public function index(): void
    {
        if (!Settings::bool('airtime_enabled', true)) {
            $this->render('customer/data_unavailable', [
                'title' => 'Buy airtime',
                'message' => 'Airtime recharge is temporarily unavailable. Please check back shortly.',
            ]);
            return;
        }
        $networks = $this->enabledNetworks();
        if (!$networks) {
            $this->render('customer/data_unavailable', [
                'title' => 'Buy airtime',
                'message' => 'Airtime recharge is not available on any network right now. Please check back shortly.',
            ]);
            return;
        }
        $first = (int) array_key_first($networks);
        $selected = Request::int('network', $first);
        if (!isset($networks[$selected])) $selected = $first;
        $defaultNaira = (string) Settings::get('airtime_default_naira', '100');
        $sampleQuote = PricingService::airtimeQuote(Money::toKobo($defaultNaira) ?? 10000, $selected);
        $wallet = Auth::check() ? WalletService::ensureWallet(Auth::id()) : null;
        $this->render('customer/airtime', [
            'title' => 'Buy airtime',
            'networks' => $networks,
            'selectedNetwork' => $selected,
            'defaultAmount' => $defaultNaira,
            'minNaira' => (string) Settings::get('airtime_min_naira', '50'),
            'maxNaira' => (string) Settings::get('airtime_max_naira', '50000'),
            'discountLabel' => PricingService::airtimeDiscountLabel(),
            'sampleQuote' => $sampleQuote,
            'wallet' => $wallet,
            'phone' => Auth::user()['phone'] ?? '',
        ]);
    }

    public function confirm(): void
    {
        $networkId = Request::int('network_id');
        $amount = Request::str('amount');
        $phone = Request::str('phone');
        $validated = OrderService::validateAirtimePurchase($networkId, $amount, $phone);
        if (!$validated['ok']) {
            $this->flash('error', (string) $validated['message']);
            $this->redirect('/buy-airtime?network=' . $networkId);
        }
        $key = bin2hex(random_bytes(20));
        Session::put('pending_airtime', [
            'key' => $key,
            'network_id' => $networkId,
            'amount_input' => $validated['amount_input'],
            'phone' => $validated['recipient'],
        ]);
        $balance = WalletService::balanceKobo(Auth::id());
        $this->render('customer/confirm_airtime', [
            'title' => 'Confirm airtime recharge',
            'network' => $validated['network'],
            'faceValueKobo' => $validated['face_value_kobo'],
            'discountKobo' => $validated['discount_kobo'],
            'chargeKobo' => $validated['charge_kobo'],
            'providerCostKobo' => $validated['provider_cost_kobo'],
            'recipient' => $validated['recipient'],
            'key' => $key,
            'balanceKobo' => $balance,
            'sufficient' => $balance >= (int) $validated['charge_kobo'],
            'quote' => $validated['quote'],
        ]);
    }

    public function purchase(): void
    {
        $pending = Session::get('pending_airtime');
        $postedKey = Request::str('idempotency_key');
        if (!is_array($pending) || empty($pending['key']) || !hash_equals((string) $pending['key'], $postedKey)) {
            $this->flash('error', 'Recharge session expired or already submitted. Please try again.');
            $this->redirect('/buy-airtime');
        }
        $result = OrderService::createAirtimeOrder(
            Auth::id(),
            (int) $pending['network_id'],
            (string) $pending['amount_input'],
            (string) $pending['phone'],
            $postedKey
        );
        if (!$result['ok'] || !$result['order']) {
            Session::forget('pending_airtime');
            $this->flash('error', $result['message']);
            $this->redirect('/buy-airtime?network=' . (int) $pending['network_id']);
        }
        Session::forget('pending_airtime');
        $order = $result['order'];
        $type = match ($order['status']) {
            'successful' => 'success',
            'failed', 'reversed' => 'error',
            default => 'warning',
        };
        $this->flash($type, $result['message']);
        $this->redirect('/orders/' . (int) $order['id']);
    }

    /** @return array<int, array{network_id:int, network_name:string, api_percent:float, last_synced_at:?string}> */
    private function enabledNetworks(): array
    {
        $all = PricingService::airtimeNetworks();
        $enabled = PricingService::enabledAirtimeNetworks();
        $out = [];
        foreach ($all as $id => $row) {
            if (in_array($id, $enabled, true)) $out[$id] = $row;
        }
        return $out;
    }
}
