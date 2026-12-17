<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Money;
use App\Services\Provider\GladTidingsProvider;
use App\Services\Provider\ProviderResult;
use App\Support\Settings;

final class OrderService
{
    public static function provider(): GladTidingsProvider
    {
        return new GladTidingsProvider();
    }

    public static function normalizePhone(string $phone): ?string
    {
        $p = preg_replace('/[^0-9+]/', '', trim($phone)) ?? '';
        if (str_starts_with($p, '+234')) $p = '0' . substr($p, 4);
        elseif (str_starts_with($p, '234')) $p = '0' . substr($p, 3);
        if (!preg_match('/^0[789][01]\d{8}$/', $p)) return null;
        return $p;
    }

    public static function networkEnabled(int $networkId): bool
    {
        $enabled = array_filter(array_map('trim', explode(',', (string) Settings::get('enabled_networks', '1,2,3,4'))));
        return in_array((string) $networkId, $enabled, true);
    }

    public static function findPlan(string $planId): ?array
    {
        $s = Database::pdo()->prepare('SELECT * FROM data_plans WHERE provider_plan_id = ?');
        $s->execute([$planId]);
        $p = $s->fetch();
        return $p ?: null;
    }

    /** Validate purchase inputs and return plan (server-side price lookup). */
    public static function validatePurchase(string $planId, string $phone): array
    {
        if (!Settings::bool('data_enabled', true)) return ['ok' => false, 'message' => 'Data purchases are temporarily unavailable.'];
        $plan = self::findPlan($planId);
        if (!$plan) return ['ok' => false, 'message' => 'Selected data plan was not found.'];
        if ((int) $plan['active'] !== 1) return ['ok' => false, 'message' => 'Selected data plan is currently unavailable.'];
        if (!self::networkEnabled((int) $plan['network_id'])) return ['ok' => false, 'message' => 'Purchases on this network are currently disabled.'];
        if ((int) $plan['retail_price_kobo'] <= 0) return ['ok' => false, 'message' => 'Selected plan has no valid price.'];
        $recipient = self::normalizePhone($phone);
        if ($recipient === null) return ['ok' => false, 'message' => 'Enter a valid Nigerian phone number (e.g. 08031234567).'];
        $min = Money::toKobo((string) Settings::get('min_purchase_naira', '0')) ?? 0;
        $max = Money::toKobo((string) Settings::get('max_purchase_naira', '0')) ?? 0;
        if ($min > 0 && (int) $plan['retail_price_kobo'] < $min) return ['ok' => false, 'message' => 'This purchase is below the minimum allowed amount.'];
        if ($max > 0 && (int) $plan['retail_price_kobo'] > $max) return ['ok' => false, 'message' => 'This purchase exceeds the maximum allowed amount.'];
        return ['ok' => true, 'plan' => $plan, 'recipient' => $recipient];
    }

    /**
     * Validate an airtime recharge against current provider networks, limits and discount.
     * Amount is the face value the recipient receives; charge is face value minus configured discount.
     * @return array{ok:bool,message?:string,network?:array,face_value_kobo?:int,charge_kobo?:int,discount_kobo?:int,provider_cost_kobo?:int,recipient?:string,amount_input?:string,quote?:array}
     */
    public static function validateAirtimePurchase(int $networkId, string $amountInput, string $phone): array
    {
        if (!Settings::bool('airtime_enabled', true)) {
            return ['ok' => false, 'message' => 'Airtime recharge is temporarily unavailable.'];
        }
        $networks = PricingService::airtimeNetworks();
        if (!isset($networks[$networkId])) {
            return ['ok' => false, 'message' => 'Selected network is not supported for airtime recharge.'];
        }
        if (!in_array($networkId, PricingService::enabledAirtimeNetworks(), true)) {
            return ['ok' => false, 'message' => 'Airtime recharge is currently disabled on this network.'];
        }
        $faceKobo = Money::toKobo($amountInput);
        if ($faceKobo === null || $faceKobo <= 0) {
            return ['ok' => false, 'message' => 'Enter a valid airtime amount in Naira.'];
        }
        if ($faceKobo % 100 !== 0) {
            return ['ok' => false, 'message' => 'Enter a whole Naira amount for airtime recharge.'];
        }
        $min = Money::toKobo((string) Settings::get('airtime_min_naira', '50')) ?? 5000;
        $max = Money::toKobo((string) Settings::get('airtime_max_naira', '50000')) ?? 5000000;
        if ($faceKobo < $min || $faceKobo > $max) {
            return ['ok' => false, 'message' => 'Airtime amount must be between ' . Money::format($min) . ' and ' . Money::format($max) . '.'];
        }
        $recipient = self::normalizePhone($phone);
        if ($recipient === null) {
            return ['ok' => false, 'message' => 'Enter a valid Nigerian phone number (e.g. 08031234567).'];
        }
        $quote = PricingService::airtimeQuote($faceKobo, $networkId);
        if ((int) $quote['charge_kobo'] <= 0) {
            return ['ok' => false, 'message' => 'Airtime price could not be calculated.'];
        }
        return [
            'ok' => true,
            'network' => $networks[$networkId],
            'face_value_kobo' => $faceKobo,
            'charge_kobo' => (int) $quote['charge_kobo'],
            'discount_kobo' => (int) $quote['discount_kobo'],
            'provider_cost_kobo' => (int) $quote['provider_cost_kobo'],
            'recipient' => $recipient,
            'amount_input' => (string) intdiv($faceKobo, 100),
            'quote' => $quote,
        ];
    }

    /**
     * Create an airtime order, debit the discounted charge atomically, then call provider outside the transaction.
     * @return array{ok:bool,message:string,order:?array,duplicate:bool}
     */
    public static function createAirtimeOrder(int $userId, int $networkId, string $amountInput, string $phone, string $idempotencyKey): array
    {
        $validated = self::validateAirtimePurchase($networkId, $amountInput, $phone);
        if (!$validated['ok']) {
            return ['ok' => false, 'message' => (string) $validated['message'], 'order' => null, 'duplicate' => false];
        }
        $idempotencyKey = substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', $idempotencyKey) ?? '', 0, 80);
        if (strlen($idempotencyKey) < 16) {
            return ['ok' => false, 'message' => 'Invalid recharge token. Please refresh the page and retry.', 'order' => null, 'duplicate' => false];
        }
        $pdo = Database::pdo();
        $user = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $user->execute([$userId]);
        $u = $user->fetch();
        if (!$u || $u['status'] !== 'active') {
            return ['ok' => false, 'message' => 'Your account is not active.', 'order' => null, 'duplicate' => false];
        }

        $network = $validated['network'];
        $faceKobo = (int) $validated['face_value_kobo'];
        $charge = (int) $validated['charge_kobo'];
        $recipient = (string) $validated['recipient'];
        $networkName = (string) $network['network_name'];
        $planName = $networkName . ' Airtime ' . Money::format($faceKobo);

        $result = Database::immediate(function () use ($pdo, $userId, $networkId, $networkName, $faceKobo, $charge, $recipient, $planName, $validated, $idempotencyKey) {
            $dup = $pdo->prepare('SELECT * FROM orders WHERE idempotency_key = ?');
            $dup->execute([$idempotencyKey]);
            $existing = $dup->fetch();
            if ($existing) {
                return ['ok' => true, 'message' => 'This airtime recharge was already submitted.', 'order' => $existing, 'duplicate' => true];
            }
            $wallet = WalletService::ensureWallet($userId, $pdo);
            if ((int) $wallet['balance_kobo'] < $charge) {
                return ['ok' => false, 'message' => 'Insufficient wallet balance. You need ' . Money::format($charge - (int) $wallet['balance_kobo']) . ' more. Please fund your wallet.', 'order' => null, 'duplicate' => false];
            }
            $merchantRef = 'KA' . gmdate('ymdHis') . strtoupper(bin2hex(random_bytes(3)));
            $now = Database::now();
            $ins = $pdo->prepare('INSERT INTO orders (user_id, service, network_id, network_name, plan_id, plan_name, allowance, validity, recipient, amount_kobo, provider_cost_kobo, face_value_kobo, status, merchant_ref, idempotency_key, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([
                $userId, 'airtime', $networkId, $networkName, 'airtime', $planName, Money::format($faceKobo, false), 'Instant', $recipient,
                $charge, (int) $validated['provider_cost_kobo'], $faceKobo, 'pending', $merchantRef, $idempotencyKey, $now, $now,
            ]);
            $orderId = (int) $pdo->lastInsertId();
            self::event($pdo, $orderId, 'created', 'Airtime recharge created: ' . $planName . ' for ' . $recipient);
            WalletService::applyEntry(
                $userId, 'debit', $charge, 'airtime_purchase', 'order:' . $merchantRef . ':debit',
                'Airtime recharge: ' . $planName . ' for ' . $recipient,
                'customer', $userId, $orderId
            );
            self::event($pdo, $orderId, 'debited', 'Wallet debited ' . Money::format($charge) . ' (face value ' . Money::format($faceKobo) . ', discount ' . Money::format($faceKobo - $charge) . ')');
            $s = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
            $s->execute([$orderId]);
            return ['ok' => true, 'message' => 'Airtime recharge created.', 'order' => $s->fetch(), 'duplicate' => false];
        });

        if (!$result['ok'] || $result['duplicate']) return $result;
        $order = self::submitAirtimeToProvider((int) $result['order']['id']);
        return ['ok' => true, 'message' => self::customerMessage($order), 'order' => $order, 'duplicate' => false];
    }

    /** Call provider outside DB transaction for an airtime order and reconcile result. */
    public static function submitAirtimeToProvider(int $orderId): array
    {
        $order = self::findOrder($orderId);
        if (!$order) throw new \RuntimeException('Order not found.');
        if (!in_array($order['status'], ['pending', 'unknown'], true)) return $order;
        $faceKobo = (int) ($order['face_value_kobo'] ?? 0);
        if ($faceKobo <= 0) {
            return self::applyProviderResult($orderId, ProviderResult::failure('Airtime order is missing the recharge face value.', 'failed'), 'provider_response');
        }
        $result = self::provider()->purchaseAirtime([
            'network' => (int) $order['network_id'],
            'amount_kobo' => $faceKobo,
            'mobile_number' => (string) $order['recipient'],
            'customer_ref' => (string) $order['merchant_ref'],
        ]);
        return self::applyProviderResult($orderId, $result, 'provider_response');
    }

    /**
     * Create order, debit wallet atomically, then call provider outside the transaction.
     * @return array{ok:bool,message:string,order:?array,duplicate:bool}
     */
    public static function createOrder(int $userId, string $planId, string $phone, string $idempotencyKey): array
    {
        $validated = self::validatePurchase($planId, $phone);
        if (!$validated['ok']) return ['ok' => false, 'message' => $validated['message'], 'order' => null, 'duplicate' => false];
        $plan = $validated['plan'];
        $recipient = $validated['recipient'];
        $idempotencyKey = substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', $idempotencyKey) ?? '', 0, 80);
        if (strlen($idempotencyKey) < 16) return ['ok' => false, 'message' => 'Invalid purchase token. Please refresh the page and retry.', 'order' => null, 'duplicate' => false];

        $pdo = Database::pdo();
        $user = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $user->execute([$userId]);
        $u = $user->fetch();
        if (!$u || $u['status'] !== 'active') return ['ok' => false, 'message' => 'Your account is not active.', 'order' => null, 'duplicate' => false];

        $result = Database::immediate(function () use ($pdo, $userId, $plan, $recipient, $idempotencyKey) {
            $dup = $pdo->prepare('SELECT * FROM orders WHERE idempotency_key = ?');
            $dup->execute([$idempotencyKey]);
            $existing = $dup->fetch();
            if ($existing) return ['ok' => true, 'message' => 'This purchase was already submitted.', 'order' => $existing, 'duplicate' => true];

            $wallet = WalletService::ensureWallet($userId, $pdo);
            $price = (int) $plan['retail_price_kobo'];
            if ((int) $wallet['balance_kobo'] < $price) {
                return ['ok' => false, 'message' => 'Insufficient wallet balance. You need ' . Money::format($price - (int) $wallet['balance_kobo']) . ' more. Please fund your wallet.', 'order' => null, 'duplicate' => false];
            }
            $merchantRef = 'KR' . gmdate('ymdHis') . strtoupper(bin2hex(random_bytes(3)));
            $now = Database::now();
            $ins = $pdo->prepare('INSERT INTO orders (user_id, service, network_id, network_name, plan_id, plan_name, allowance, validity, recipient, amount_kobo, provider_cost_kobo, status, merchant_ref, idempotency_key, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([
                $userId, 'data', (int) $plan['network_id'], (string) $plan['network_name'], (string) $plan['provider_plan_id'],
                (string) $plan['plan_name'], (string) $plan['allowance'], (string) $plan['validity'], $recipient,
                $price, (int) $plan['provider_price_kobo'], 'pending', $merchantRef, $idempotencyKey, $now, $now,
            ]);
            $orderId = (int) $pdo->lastInsertId();
            self::event($pdo, $orderId, 'created', 'Order created for ' . $plan['plan_name'] . ' to ' . $recipient);
            WalletService::applyEntry(
                $userId, 'debit', $price, 'data_purchase', 'order:' . $merchantRef . ':debit',
                'Data purchase: ' . $plan['plan_name'] . ' for ' . $recipient,
                'customer', $userId, $orderId
            );
            self::event($pdo, $orderId, 'debited', 'Wallet debited ' . Money::format($price));
            $s = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
            $s->execute([$orderId]);
            return ['ok' => true, 'message' => 'Order created.', 'order' => $s->fetch(), 'duplicate' => false];
        });

        if (!$result['ok'] || $result['duplicate']) return $result;
        $order = self::submitToProvider((int) $result['order']['id']);
        return ['ok' => true, 'message' => self::customerMessage($order), 'order' => $order, 'duplicate' => false];
    }

    private static function event(\PDO $pdo, int $orderId, string $event, string $detail = ''): void
    {
        $s = $pdo->prepare('INSERT INTO order_events (order_id, event, detail, created_at) VALUES (?, ?, ?, ?)');
        $s->execute([$orderId, $event, $detail, Database::now()]);
    }

    public static function findOrder(int $orderId): ?array
    {
        $s = Database::pdo()->prepare('SELECT * FROM orders WHERE id = ?');
        $s->execute([$orderId]);
        $o = $s->fetch();
        return $o ?: null;
    }

    public static function events(int $orderId): array
    {
        $s = Database::pdo()->prepare('SELECT * FROM order_events WHERE order_id = ? ORDER BY id ASC');
        $s->execute([$orderId]);
        return $s->fetchAll();
    }

    private static function customerMessage(array $order): string
    {
        if (($order['service'] ?? 'data') === 'airtime') {
            return match ($order['status'] ?? '') {
                'successful' => 'Success! Your airtime recharge was confirmed by the provider.',
                'pending' => 'Your airtime recharge is pending with the provider. We will keep checking its status — no need to buy again.',
                'unknown' => 'Your airtime recharge is being reviewed by the provider. We will update it automatically; do not buy again.',
                'failed' => 'The provider could not complete this airtime recharge. Your wallet has been refunded.',
                'reversed' => 'The provider reversed this airtime recharge. Your wallet has been refunded.',
                default => 'Airtime recharge submitted.',
            };
        }
        return match ($order['status'] ?? '') {
            'successful' => 'Success! Your data purchase was confirmed by the provider.',
            'pending' => 'Your order is pending with the provider. We will keep checking its status — no need to buy again.',
            'unknown' => 'Your order is being reviewed by the provider. We will update it automatically; do not buy again.',
            'failed' => 'The provider could not complete this purchase. Your wallet has been refunded.',
            'reversed' => 'The provider reversed this purchase. Your wallet has been refunded.',
            default => 'Order submitted.',
        };
    }

    /** Call provider outside DB transaction and reconcile result into the order. */
    public static function submitToProvider(int $orderId): array
    {
        $order = self::findOrder($orderId);
        if (!$order) throw new \RuntimeException('Order not found.');
        if (!in_array($order['status'], ['pending', 'unknown'], true)) return $order;

        $provider = self::provider();
        $result = $provider->purchaseData([
            'network' => (int) $order['network_id'],
            'mobile_number' => $order['recipient'],
            'plan' => (string) $order['plan_id'],
            'customer_ref' => $order['merchant_ref'],
        ]);
        return self::applyProviderResult($orderId, $result, 'provider_response');
    }

    /** Persist normalized provider result. Safe to call repeatedly (idempotent refunds). */
    public static function applyProviderResult(int $orderId, ProviderResult $result, string $eventPrefix = 'provider'): array
    {
        $notifyEvent = null;
        $order = Database::immediate(function () use ($orderId, $result, $eventPrefix, &$notifyEvent) {
            $pdo = Database::pdo();
            $s = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
            $s->execute([$orderId]);
            $order = $s->fetch();
            if (!$order) throw new \RuntimeException('Order not found.');
            $now = Database::now();
            $normalized = $result->status;
            if (!in_array($normalized, ['pending', 'successful', 'failed', 'reversed', 'unknown'], true)) $normalized = 'unknown';
            $rawResponse = json_encode(Logger::sanitize($result->toArray()), JSON_UNESCAPED_SLASHES);
            if (strlen($rawResponse) > 12000) $rawResponse = substr($rawResponse, 0, 12000);
            $providerRef = $result->providerReference ?: $order['provider_reference'];

            $newStatus = $order['status'];
            $refunded = false;
            if ($order['status'] === 'successful') {
                // Successful orders are never downgraded by a casual refresh.
            } elseif (in_array($normalized, ['successful', 'pending', 'unknown'], true)) {
                $newStatus = $normalized;
            } elseif ($normalized === 'failed' || $normalized === 'reversed') {
                $newStatus = $normalized;
                $refunded = self::refundIfEligible($orderId, $pdo);
            }

            $upd = $pdo->prepare('UPDATE orders SET status = ?, provider_reference = ?, provider_status = ?, provider_message = ?, provider_response = ?, last_checked_at = ?, updated_at = ? WHERE id = ?');
            $upd->execute([$newStatus, $providerRef, $result->rawStatus ?? $normalized, $result->message, $rawResponse, $now, $now, $orderId]);
            $detail = 'Provider status: ' . ($result->rawStatus ?? $normalized) . ' → ' . $newStatus . ($refunded ? ' (wallet refunded)' : '');
            self::event($pdo, $orderId, $eventPrefix . '_' . $normalized, $detail);
            if ($refunded && $order['status'] !== 'successful') self::event($pdo, $orderId, 'refunded', 'Wallet credited ' . Money::format((int) $order['amount_kobo']) . ' (automatic refund)');

            if ($order['status'] !== $newStatus) {
                if ($newStatus === 'successful') $notifyEvent = 'order_successful';
                elseif (in_array($newStatus, ['failed', 'reversed'], true)) $notifyEvent = 'order_failed';
            }
            $s->execute([$orderId]);
            return $s->fetch();
        });

        if ($notifyEvent !== null) self::notifyOrder($order, $notifyEvent);
        return $order;
    }

    /** Credit the customer exactly once for an order. Must be called inside a write transaction. */
    public static function refundIfEligible(int $orderId, \PDO $pdo): bool
    {
        $s = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
        $s->execute([$orderId]);
        $order = $s->fetch();
        if (!$order || $order['refunded_at'] !== null) return false;
        $ref = 'refund:' . $order['merchant_ref'];
        if (WalletService::findByReference($ref)) return false;
        WalletService::applyEntry(
            (int) $order['user_id'], 'credit', (int) $order['amount_kobo'], 'order_refund', $ref,
            'Refund for order ' . $order['merchant_ref'] . ' (' . $order['plan_name'] . ')',
            'system', null, $orderId
        );
        $pdo->prepare('UPDATE orders SET refunded_at = ?, updated_at = ? WHERE id = ?')->execute([Database::now(), Database::now(), $orderId]);
        return true;
    }

    /** Requery provider for one order. Only pending/unknown orders are rechecked. */
    public static function requeryOrder(int $orderId): array
    {
        $order = self::findOrder($orderId);
        if (!$order) return ['ok' => false, 'message' => 'Order not found.', 'order' => null];
        if (!in_array($order['status'], ['pending', 'unknown'], true)) {
            return ['ok' => true, 'message' => 'Order is already ' . $order['status'] . '; no requery needed.', 'order' => $order];
        }
        $ref = (string) ($order['provider_reference'] ?? '');
        if ($ref === '') {
            return ['ok' => false, 'message' => 'Order has no provider reference yet; it remains pending for manual review.', 'order' => $order];
        }
        $isAirtime = ($order['service'] ?? 'data') === 'airtime';
        $result = $isAirtime
            ? self::provider()->getAirtimeStatus($ref)
            : self::provider()->getTransactionStatus($ref);
        $pdo = Database::pdo();
        $pdo->prepare('UPDATE orders SET requery_count = requery_count + 1, last_checked_at = ?, updated_at = ? WHERE id = ?')
            ->execute([Database::now(), Database::now(), $orderId]);
        $updated = self::applyProviderResult($orderId, $result, 'requery');
        return ['ok' => true, 'message' => self::customerMessage($updated), 'order' => $updated];
    }

    /** Reconcile pending/unknown orders honoring configured retry interval. */
    public static function reconcile(): array
    {
        $pdo = Database::pdo();
        $interval = max(1, (int) Settings::get('reconcile_interval_minutes', 10));
        $cutoff = gmdate('Y-m-d H:i:s', time() - $interval * 60);
        $stmt = $pdo->prepare("SELECT id FROM orders WHERE status IN ('pending','unknown') AND (last_checked_at IS NULL OR last_checked_at <= ?) ORDER BY id ASC LIMIT 50");
        $stmt->execute([$cutoff]);
        $ids = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        $checked = 0; $succeeded = 0; $failed = 0; $stillPending = 0;
        foreach ($ids as $id) {
            try {
                $res = self::requeryOrder((int) $id);
                $checked++;
                $status = $res['order']['status'] ?? 'pending';
                if ($status === 'successful') $succeeded++;
                elseif (in_array($status, ['failed', 'reversed'], true)) $failed++;
                else $stillPending++;
            } catch (\Throwable $e) {
                Logger::error('Reconcile error', ['order_id' => $id, 'message' => $e->getMessage()]);
            }
        }
        return ['checked' => $checked, 'succeeded' => $succeeded, 'failed' => $failed, 'still_pending' => $stillPending, 'ran_at' => Database::now()];
    }

    public static function notifyOrder(array $order, string $event): void
    {
        $pdo = Database::pdo();
        $u = $pdo->prepare('SELECT name, email, phone FROM users WHERE id = ?');
        $u->execute([(int) $order['user_id']]);
        $user = $u->fetch() ?: [];
        $isAirtime = ($order['service'] ?? 'data') === 'airtime';
        $lines = [
            ($event === 'order_successful' ? '✅ ' : '❌ ') . ($isAirtime ? 'Airtime recharge ' : 'Data order ') . status_label($order['status']),
            'Ref: ' . $order['merchant_ref'],
            'Customer: ' . ($user['name'] ?? 'N/A') . ' (' . ($user['email'] ?? 'N/A') . ')',
            'Plan: ' . $order['plan_name'] . ' (' . $order['plan_id'] . ')',
            'Recipient: ' . $order['recipient'],
        ];
        if ($isAirtime && !empty($order['face_value_kobo'])) {
            $lines[] = 'Recharge value: ' . Money::format((int) $order['face_value_kobo']);
        }
        $lines[] = 'Amount: ' . Money::format((int) $order['amount_kobo']);
        $lines[] = 'Provider: ' . Settings::get('provider_name', 'GladTidings');
        if (!empty($order['provider_reference'])) $lines[] = 'Provider ref: ' . $order['provider_reference'];
        if (!empty($order['refunded_at'])) $lines[] = 'Wallet refunded: ' . Money::format((int) $order['amount_kobo']);
        NotificationService::notify($event, implode("\n", $lines));
    }

    /** Report pending orders beyond threshold. */
    public static function stalePendingReport(): array
    {
        $maxAge = max(1, (int) Settings::get('reconcile_max_age_minutes', 180));
        $cutoff = gmdate('Y-m-d H:i:s', time() - $maxAge * 60);
        $s = Database::pdo()->prepare("SELECT COUNT(*) FROM orders WHERE status IN ('pending','unknown') AND created_at <= ?");
        $s->execute([$cutoff]);
        return ['threshold_minutes' => $maxAge, 'count' => (int) $s->fetchColumn()];
    }
}
