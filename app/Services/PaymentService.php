<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Money;
use App\Support\Settings;

/**
 * Rivo payment gateway adapter (wallet funding).
 * Docs: rivo-api.md — base URL https://rivo.rayyantech.com.ng/
 * Auth: X-API-KEY: <full key>. Amounts are in Naira (not kobo).
 */
final class PaymentService
{
    private string $baseUrl;
    private string $apiKey;
    private int $timeout;
    private int $connectTimeout;
    /** @var callable|null Optional transport override for tests: fn(method,url,headers,body,timeout): array */
    private $transport;

    public function __construct(?array $override = null, ?callable $transport = null)
    {
        $get = static fn(string $k, mixed $d = '') => $override[$k] ?? Settings::get($k, $d);
        $this->transport = $transport;
        $this->baseUrl = rtrim((string) $get('rivo_base_url', 'https://rivo.rayyantech.com.ng/'), '/');
        $this->apiKey = trim((string) $get('rivo_api_key', ''));
        $this->timeout = 30;
        $this->connectTimeout = 10;
    }

    public function isEnabled(): bool
    {
        return Settings::bool('rivo_enabled') && $this->apiKey !== '';
    }

    /** @return array{ok:bool,status:int,data:array,error:?string} */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        $headers = ['X-API-KEY: ' . $this->apiKey, 'Accept: application/json'];
        if ($method !== 'GET') $headers[] = 'Content-Type: application/json';
        $payload = $method !== 'GET' ? json_encode($body ?? [], JSON_UNESCAPED_SLASHES) : null;
        if ($this->transport !== null) {
            $r = ($this->transport)($method, $url, $headers, $payload, $this->timeout);
            $raw = $r['raw'] ?? false;
            $http = (int) ($r['http'] ?? 0);
            $err = (string) ($r['error'] ?? '');
        } else {
            $ch = curl_init($url);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_USERAGENT => 'KhaleefahReload/1.0',
            ];
            if ($method !== 'GET') $opts[CURLOPT_POSTFIELDS] = $payload;
            $opts[CURLOPT_HTTPHEADER] = $headers;
            curl_setopt_array($ch, $opts);
            $raw = curl_exec($ch);
            $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
        }
        if ($raw === false || $err !== '') {
            Logger::warning('Rivo transport error', ['method' => $method, 'path' => $path, 'http' => $http, 'error' => $err]);
            return ['ok' => false, 'status' => $http, 'data' => [], 'error' => 'Payment provider is unavailable. Please try again shortly.'];
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            Logger::warning('Rivo returned non-JSON', ['method' => $method, 'path' => $path, 'http' => $http]);
            return ['ok' => false, 'status' => $http, 'data' => [], 'error' => 'Unexpected response from the payment provider.'];
        }
        if ($http < 200 || $http >= 300) {
            $msg = $decoded['message'] ?? $decoded['error'] ?? 'Payment request failed.';
            if (is_array($msg)) $msg = json_encode($msg);
            Logger::warning('Rivo HTTP error', ['method' => $method, 'path' => $path, 'http' => $http, 'provider_message' => substr((string) $msg, 0, 200)]);
            return ['ok' => false, 'status' => $http, 'data' => $decoded, 'error' => (string) $msg];
        }
        return ['ok' => true, 'status' => $http, 'data' => $decoded, 'error' => null];
    }

    public function testConnection(): array
    {
        if ($this->apiKey === '') return ['ok' => false, 'message' => 'Rivo API key is not configured.'];
        $res = $this->request('GET', '/api/v1/balance');
        if (!$res['ok']) {
            $msg = ($res['status'] === 401 || $res['status'] === 403) ? 'Rivo rejected the API key (HTTP ' . $res['status'] . ').' : ($res['error'] ?? 'Connection failed.');
            return ['ok' => false, 'message' => $msg];
        }
        return ['ok' => true, 'message' => 'Rivo connection successful.', 'data' => ['currency' => $res['data']['currency'] ?? 'NGN', 'total_received' => $res['data']['total_received'] ?? 0, 'accounts' => count($res['data']['accounts'] ?? [])]];
    }

    /** Start a wallet-funding payment session. Returns ok/message/payment. */
    public function startFunding(int $userId, int $amountKobo): array
    {
        if (!$this->isEnabled()) return ['ok' => false, 'message' => 'Online wallet funding is currently unavailable. Please contact support.', 'payment' => null];
        $min = Money::toKobo((string) Settings::get('min_funding_naira', '100')) ?? 10000;
        $max = Money::toKobo((string) Settings::get('max_funding_naira', '500000')) ?? 50000000;
        if ($amountKobo < $min) return ['ok' => false, 'message' => 'Minimum funding amount is ' . Money::format($min) . '.', 'payment' => null];
        if ($amountKobo > $max) return ['ok' => false, 'message' => 'Maximum funding amount is ' . Money::format($max) . '.', 'payment' => null];

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user) return ['ok' => false, 'message' => 'Account not found.', 'payment' => null];

        // Reuse a recent pending session for the same user & amount (avoids duplicate sessions).
        $reuse = $pdo->prepare("SELECT * FROM payments WHERE user_id = ? AND amount_kobo = ? AND status IN ('pending','processing') AND authorization_url IS NOT NULL AND created_at >= ? ORDER BY id DESC LIMIT 1");
        $reuse->execute([$userId, $amountKobo, gmdate('Y-m-d H:i:s', time() - 1800)]);
        $existing = $reuse->fetch();
        if ($existing) return ['ok' => true, 'message' => 'Resuming your pending payment session.', 'payment' => $existing, 'reused' => true];

        $hour = gmdate('YmdH');
        $idempotencyKey = hash('sha256', $userId . '|' . $amountKobo . '|' . $hour);
        $payload = [
            'amount' => Money::toRivoAmount($amountKobo),
            'email' => $user['email'],
            'redirect_url' => url('/payments/rivo/callback'),
            'idempotency_key' => $idempotencyKey,
        ];
        $res = $this->request('POST', '/api/v1/payment/create', $payload);
        if (!$res['ok']) return ['ok' => false, 'message' => $res['error'] ?? 'Could not start payment.', 'payment' => null];
        $data = $res['data'];
        if (($data['status'] ?? null) !== true || empty($data['reference']) || empty($data['authorization_url'])) {
            return ['ok' => false, 'message' => 'Payment provider did not return a checkout link.', 'payment' => null];
        }
        $reference = (string) $data['reference'];
        $authUrl = (string) $data['authorization_url'];
        if (!preg_match('#^https?://#i', $authUrl)) return ['ok' => false, 'message' => 'Payment provider returned an invalid checkout link.', 'payment' => null];
        $now = Database::now();
        $payableKobo = isset($data['payable_amount']) && is_numeric($data['payable_amount']) ? Money::nairaToKobo($data['payable_amount']) : null;
        $raw = Logger::sanitize($data);
        $rawJson = json_encode($raw, JSON_UNESCAPED_SLASHES);

        // Idempotent insert: provider may reuse the same reference for the same idempotency_key.
        $existing = $pdo->prepare('SELECT * FROM payments WHERE reference = ?');
        $existing->execute([$reference]);
        $row = $existing->fetch();
        if ($row) {
            $upd = $pdo->prepare('UPDATE payments SET authorization_url = ?, payable_amount_kobo = ?, provider_response = ?, updated_at = ? WHERE id = ?');
            $upd->execute([$authUrl, $payableKobo, $rawJson, $now, (int) $row['id']]);
            $id = (int) $row['id'];
        } else {
            $ins = $pdo->prepare('INSERT INTO payments (user_id, provider, reference, idempotency_key, amount_kobo, payable_amount_kobo, status, authorization_url, redirect_url, provider_response, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([$userId, 'rivo', $reference, $idempotencyKey, $amountKobo, $payableKobo, 'pending', $authUrl, $payload['redirect_url'], $rawJson, $now, $now]);
            $id = (int) $pdo->lastInsertId();
        }
        $s = $pdo->prepare('SELECT * FROM payments WHERE id = ?');
        $s->execute([$id]);
        return ['ok' => true, 'message' => 'Payment session created.', 'payment' => $s->fetch(), 'reused' => false];
    }

    /** Map Rivo lifecycle string status to local status. */
    public static function mapStatus(mixed $status): string
    {
        if (is_bool($status)) return $status ? 'pending' : 'failed';
        $s = strtoupper(trim((string) $status));
        return match ($s) {
            'SUCCESS', 'SUCCESSFUL', 'PAID' => 'successful',
            'PROCESSING' => 'processing',
            'PENDING' => 'pending',
            'EXPIRED' => 'expired',
            'FAILED', 'CANCELLED', 'CANCELED' => 'failed',
            default => 'pending',
        };
    }

    /**
     * Authoritatively verify a payment with Rivo and credit the wallet exactly once.
     * @return array{ok:bool,verified:bool,status:string,message:string,payment:?array}
     */
    public function verify(string $reference, ?int $ownerUserId = null): array
    {
        $pdo = Database::pdo();
        $find = $pdo->prepare('SELECT * FROM payments WHERE reference = ?');
        $find->execute([$reference]);
        $payment = $find->fetch();
        if (!$payment) return ['ok' => false, 'verified' => false, 'status' => 'missing', 'message' => 'Payment session not found.', 'payment' => null];
        if ($ownerUserId !== null && (int) $payment['user_id'] !== $ownerUserId) {
            return ['ok' => false, 'verified' => false, 'status' => 'forbidden', 'message' => 'You do not have access to this payment.', 'payment' => null];
        }
        if ($payment['status'] === 'successful') {
            return ['ok' => true, 'verified' => true, 'status' => 'successful', 'message' => 'Payment already confirmed.', 'payment' => $payment];
        }
        if ($this->apiKey === '') return ['ok' => false, 'verified' => false, 'status' => $payment['status'], 'message' => 'Rivo API key is not configured.', 'payment' => $payment];

        $res = $this->request('POST', '/api/v1/payment/verify', ['reference' => $reference]);
        if (!$res['ok']) {
            return ['ok' => false, 'verified' => false, 'status' => $payment['status'], 'message' => $res['error'] ?? 'Could not verify payment right now. Please try again.', 'payment' => $payment];
        }
        $data = $res['data'];
        $statusRaw = $data['status'] ?? '';
        // Guard against boolean status on wrong endpoint; verify returns a string lifecycle state.
        $status = self::mapStatus($statusRaw);
        $now = Database::now();
        $responseJson = json_encode(Logger::sanitize($data), JSON_UNESCAPED_SLASHES);

        if ($status !== 'successful') {
            $upd = $pdo->prepare('UPDATE payments SET status = ?, provider_response = ?, updated_at = ? WHERE id = ? AND status != ?');
            $upd->execute([$status, $responseJson, $now, (int) $payment['id'], 'successful']);
            $find->execute([$reference]);
            $fresh = $find->fetch();
            $message = match ($status) {
                'expired' => 'This payment session expired. Start a new funding request.',
                'failed' => 'The payment failed. You were not charged.',
                'processing' => 'Your transfer is being confirmed. Please check again in a moment.',
                default => 'Payment is still pending. Complete the bank transfer, then confirm again.',
            };
            return ['ok' => true, 'verified' => false, 'status' => $status, 'message' => $message, 'payment' => $fresh];
        }

        // SUCCESS: verify amount before crediting.
        $paidNaira = $data['amount'] ?? $data['paid_amount'] ?? null;
        $paidKobo = is_numeric($paidNaira) ? Money::nairaToKobo($paidNaira) : null;
        if ($paidKobo === null || $paidKobo !== (int) $payment['amount_kobo']) {
            Logger::warning('Rivo amount mismatch — credit blocked', [
                'reference' => $reference, 'expected_kobo' => (int) $payment['amount_kobo'], 'provider_amount' => $paidNaira,
            ]);
            $upd = $pdo->prepare('UPDATE payments SET provider_response = ?, updated_at = ? WHERE id = ?');
            $upd->execute([$responseJson, $now, (int) $payment['id']]);
            return ['ok' => false, 'verified' => false, 'status' => 'amount_mismatch', 'message' => 'Payment amount did not match the expected amount. Please contact support.', 'payment' => $payment];
        }

        $credited = false;
        $fresh = Database::immediate(function () use ($pdo, $payment, $data, $responseJson, $now, $reference, $paidKobo, &$credited) {
            $s = $pdo->prepare('SELECT * FROM payments WHERE id = ?');
            $s->execute([(int) $payment['id']]);
            $current = $s->fetch();
            if (!$current || $current['status'] === 'successful') return $current;
            $upd = $pdo->prepare("UPDATE payments SET status = 'successful', paid_amount_kobo = ?, provider_response = ?, verified_at = ?, updated_at = ? WHERE id = ?");
            $upd->execute([$paidKobo, $responseJson, $now, $now, (int) $payment['id']]);
            WalletService::applyEntry(
                (int) $payment['user_id'],
                'credit',
                (int) $payment['amount_kobo'],
                'wallet_funding',
                'rivo:' . $reference,
                'Wallet funding via Rivo (' . $reference . ')',
                'customer',
                (int) $payment['user_id'],
                null,
                (int) $payment['id']
            );
            $credited = true;
            $s->execute([(int) $payment['id']]);
            return $s->fetch();
        });

        if ($credited) {
            $userStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = ?');
            $userStmt->execute([(int) $payment['user_id']]);
            $u = $userStmt->fetch();
            NotificationService::notify('wallet_funded', "💰 Wallet funded\nUser: " . ($u['name'] ?? 'Customer') . "\nAmount: " . Money::format((int) $payment['amount_kobo']) . "\nReference: {$reference}\nGateway: Rivo");
        }
        return ['ok' => true, 'verified' => true, 'status' => 'successful', 'message' => 'Payment confirmed. Your wallet has been credited.', 'payment' => $fresh];
    }

    public function pollStatus(string $reference, ?int $ownerUserId = null): array
    {
        $pdo = Database::pdo();
        $find = $pdo->prepare('SELECT * FROM payments WHERE reference = ?');
        $find->execute([$reference]);
        $payment = $find->fetch();
        if (!$payment) return ['ok' => false, 'status' => 'missing', 'message' => 'Payment not found.'];
        if ($ownerUserId !== null && (int) $payment['user_id'] !== $ownerUserId) return ['ok' => false, 'status' => 'forbidden', 'message' => 'Forbidden.'];
        return ['ok' => true, 'status' => $payment['status'], 'message' => status_label($payment['status'])];
    }
}
