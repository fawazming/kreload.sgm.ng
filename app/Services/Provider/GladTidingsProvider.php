<?php
declare(strict_types=1);

namespace App\Services\Provider;

use App\Core\Logger;
use App\Core\Money;
use App\Support\Settings;

/**
 * GladTidings Infrastructure adapter.
 *
 * Verified contract (GladtidingsDataDoc collection, fetched from the public Postman API):
 *  - Auth: Authorization: Token <API_TOKEN>, Content-Type: application/json
 *  - Plans: GET  /api/services/ (public) → { data_plans: [ { name, items: [...] } ] }
 *  - Buy data: POST /api/data/  body { network, mobile_number, plan, Ported_number }
 *      201 → { id, ident, Status, network, plan_name, plan_amount, ... }
 *  - Requery: GET /api/data/requery/{ident} → same transaction shape with Status
 *  - Buy airtime: POST /api/topup/ body { network, amount, mobile_number, Ported_number, airtime_type }
 *      201 → { id, ident, Status, network, mobile_number, amount, paid_amount, plan_network, ... }
 *  - Airtime status: GET /api/topup/{id} → same transaction shape with Status
 *  - Wallet: GET /api/v2/Wallet_summary/ (or POST /api/Wallet_summary/)
 *  - User: GET /api/user/
 */
final class GladTidingsProvider implements ServiceProviderInterface
{
    private string $baseUrl;
    private string $token;
    private string $scheme;
    private string $mode;
    private int $connectTimeout;
    private int $timeout;
    /** @var callable|null Optional transport override for tests: fn(method,url,headers,body,timeout): array */
    private $transport;

    public function __construct(?array $override = null, ?callable $transport = null)
    {
        $this->transport = $transport;
        $get = static fn(string $k, mixed $d = '') => $override[$k] ?? Settings::get($k, $d);
        $this->baseUrl = rtrim((string) $get('gladtidings_base_url', 'https://www.gladtidingsdata.com'), '/');
        $this->token = trim((string) $get('gladtidings_api_token', ''));
        $this->scheme = strtolower((string) $get('gladtidings_auth_scheme', 'token'));
        $this->mode = strtolower((string) $get('provider_mode', 'live'));
        $this->connectTimeout = max(2, (int) $get('gladtidings_connect_timeout', 10));
        $this->timeout = max(5, (int) $get('gladtidings_timeout', 30));
    }

    public function isMock(): bool
    {
        return $this->mode === 'mock';
    }

    private function path(string $key, string $default): string
    {
        $p = (string) Settings::get($key, $default);
        return '/' . ltrim($p, '/');
    }

    private function authHeader(): string
    {
        return match ($this->scheme) {
            'token' => 'Authorization: Token ' . $this->token,
            'bearer' => 'Authorization: Bearer ' . $this->token,
            'raw' => 'Authorization: ' . $this->token,
            default => 'Authorization: Token ' . $this->token,
        };
    }

    public function testConnection(): ProviderResult
    {
        if ($this->isMock()) {
            return new ProviderResult(true, 'successful', null, 'Mock provider is active (no live requests are sent).', 'mock', ['mode' => 'mock'], 200);
        }
        if ($this->token === '') {
            return ProviderResult::failure('GladTidings API token is not configured.');
        }
        $res = $this->request('GET', $this->path('gladtidings_user_path', '/api/user/'));
        if (!$res['ok']) return ProviderResult::failure($res['error'] ?? 'Connection failed.', 'unknown', $res['http'] ?? null);
        return new ProviderResult(true, 'successful', null, 'Connected to GladTidings successfully.', 'ok', $this->sanitizeData($res['data'] ?? []), $res['http']);
    }

    public function getDataPlans(?string $network = null): ProviderResult
    {
        if ($this->isMock()) {
            return new ProviderResult(true, 'successful', null, 'Mock catalogue loaded.', 'mock', ['data_plans' => self::mockPlans(), 'airtime_percentages' => self::mockAirtimePercentages()], 200);
        }
        $res = $this->request('GET', $this->path('gladtidings_data_plans_path', '/api/services/'), [], false);
        if (!$res['ok']) return ProviderResult::failure($res['error'] ?? 'Could not load data plans.', 'unknown', $res['http'] ?? null);
        $json = $res['data'] ?? [];
        if (!isset($json['data_plans']) || !is_array($json['data_plans'])) {
            return ProviderResult::failure('Unexpected plan catalogue response from provider.', 'unknown', $res['http'] ?? null);
        }
        return new ProviderResult(true, 'successful', null, 'Catalogue fetched.', 'ok', ['data_plans' => $json['data_plans'], 'airtime_percentages' => $json['airtime_percentages'] ?? []], $res['http']);
    }

    public function purchaseData(array $payload): ProviderResult
    {
        $network = (int) ($payload['network'] ?? 0);
        $plan = (string) ($payload['plan'] ?? '');
        $phone = (string) ($payload['mobile_number'] ?? '');
        $ref = (string) ($payload['customer_ref'] ?? '');
        if ($network <= 0 || $plan === '' || $phone === '') {
            return ProviderResult::failure('Invalid purchase payload.', 'failed', null);
        }
        if ($this->isMock()) {
            $ident = 'MOCK' . strtoupper(bin2hex(random_bytes(4)));
            $mode = strtolower((string) ($payload['mock_outcome'] ?? Settings::get('mock_outcome', 'successful')));
            $status = match ($mode) {
                'pending' => 'pending',
                'failed' => 'failed',
                'unknown' => 'unknown',
                default => 'successful',
            };
            return new ProviderResult(true, $status, $ident, 'Mock provider response (' . $status . ').', $status, [
                'id' => random_int(100000, 999999), 'ident' => $ident, 'Status' => $status,
                'network' => $network, 'mobile_number' => $phone, 'plan' => $plan, 'customer_ref' => $ref,
            ], 201);
        }
        if ($this->token === '') {
            return ProviderResult::failure('GladTidings API token is not configured.', 'failed');
        }
        $body = [
            'network' => $network,
            'mobile_number' => $phone,
            'plan' => is_numeric($plan) ? (int) $plan : $plan,
            'Ported_number' => filter_var(Settings::get('gladtidings_ported_number', '1'), FILTER_VALIDATE_BOOLEAN),
        ];
        if ($ref !== '') $body['customer_ref'] = $ref;
        $res = $this->request('POST', $this->path('gladtidings_data_purchase_path', '/api/data/'), $body);
        if ($res['timeout'] ?? false) {
            // Ambiguous: provider may have processed the order. Never auto-retry; requery first.
            return ProviderResult::unknown('Provider timed out after submission; order will be checked before any retry.', null, null);
        }
        if (!$res['ok']) {
            $http = $res['http'] ?? null;
            $status = ($http !== null && $http >= 500) ? 'unknown' : 'failed';
            return ProviderResult::failure($res['error'] ?? 'Provider rejected the purchase.', $status, $http);
        }
        return $this->normalizeTransaction($res['data'] ?? [], $res['http'] ?? 201);
    }

    /**
     * Buy airtime via verified POST /api/topup/.
     * Payload uses amount_kobo (face value); the provider receives Naira amount.
     * Never auto-retry after an ambiguous timeout/5xx.
     */
    public function purchaseAirtime(array $payload): ProviderResult
    {
        $network = (int) ($payload['network'] ?? 0);
        $amountKobo = (int) ($payload['amount_kobo'] ?? 0);
        $phone = (string) ($payload['mobile_number'] ?? '');
        $ref = (string) ($payload['customer_ref'] ?? '');
        if ($network <= 0 || $amountKobo <= 0 || $phone === '') {
            return ProviderResult::failure('Invalid airtime purchase payload.', 'failed', null);
        }
        if ($this->isMock()) {
            $ident = 'MOCKAT' . strtoupper(bin2hex(random_bytes(4)));
            $id = random_int(2000000, 2999999);
            $mode = strtolower((string) ($payload['mock_outcome'] ?? Settings::get('mock_outcome', 'successful')));
            $status = match ($mode) {
                'pending' => 'pending',
                'failed' => 'failed',
                'unknown' => 'unknown',
                default => 'successful',
            };
            return new ProviderResult(true, $status, (string) $id, 'Mock airtime response (' . $status . ').', $status, [
                'id' => $id, 'ident' => $ident, 'airtime_type' => 'VTU', 'Status' => $status,
                'network' => $network, 'mobile_number' => $phone, 'amount' => (string) intdiv($amountKobo, 100),
                'plan_amount' => (string) intdiv($amountKobo, 100), 'customer_ref' => $ref,
            ], 201);
        }
        if ($this->token === '') {
            return ProviderResult::failure('GladTidings API token is not configured.', 'failed');
        }
        $amount = ($amountKobo % 100 === 0)
            ? intdiv($amountKobo, 100)
            : (float) Money::toNairaString($amountKobo);
        $airtimeType = strtoupper(trim((string) Settings::get('airtime_type', 'VTU')));
        if ($airtimeType === '') $airtimeType = 'VTU';
        $body = [
            'network' => $network,
            'amount' => $amount,
            'mobile_number' => $phone,
            'Ported_number' => filter_var(Settings::get('gladtidings_ported_number', '1'), FILTER_VALIDATE_BOOLEAN),
            'airtime_type' => $airtimeType,
        ];
        $res = $this->request('POST', $this->path('gladtidings_airtime_purchase_path', '/api/topup/'), $body);
        if ($res['timeout'] ?? false) {
            return ProviderResult::unknown('Provider timed out after airtime submission; order will be checked before any retry.', null, null);
        }
        if (!$res['ok']) {
            $http = $res['http'] ?? null;
            $status = ($http !== null && $http >= 500) ? 'unknown' : 'failed';
            return ProviderResult::failure($res['error'] ?? 'Provider rejected the airtime purchase.', $status, $http);
        }
        return $this->normalizeAirtimeTransaction($res['data'] ?? [], $res['http'] ?? 201);
    }

    public function getTransactionStatus(string $reference): ProviderResult
    {
        if ($reference === '') return ProviderResult::failure('Missing provider reference.', 'unknown');
        if ($this->isMock()) {
            $status = strtolower((string) Settings::get('mock_requery_status', 'successful'));
            $mapped = match ($status) { 'pending' => 'pending', 'failed' => 'failed', 'unknown' => 'unknown', default => 'successful' };
            return new ProviderResult(true, $mapped, $reference, 'Mock requery (' . $mapped . ').', $mapped, ['ident' => $reference, 'Status' => $mapped], 200);
        }
        if ($this->token === '') return ProviderResult::failure('GladTidings API token is not configured.', 'unknown');
        $path = rtrim($this->path('gladtidings_data_status_path', '/api/data/requery/'), '/') . '/' . rawurlencode($reference);
        $res = $this->request('GET', $path);
        if (($res['timeout'] ?? false)) return ProviderResult::unknown('Status check timed out.', null, $reference);
        if (!$res['ok']) {
            return ProviderResult::failure($res['error'] ?? 'Status check failed.', 'unknown', $res['http'] ?? null, $reference);
        }
        return $this->normalizeTransaction($res['data'] ?? [], $res['http'] ?? 200);
    }

    /** Requery an airtime top-up via verified GET /api/topup/{id}. */
    public function getAirtimeStatus(string $reference): ProviderResult
    {
        if ($reference === '') return ProviderResult::failure('Missing provider reference.', 'unknown');
        if ($this->isMock()) {
            $status = strtolower((string) Settings::get('mock_requery_status', 'successful'));
            $mapped = match ($status) { 'pending' => 'pending', 'failed' => 'failed', 'unknown' => 'unknown', default => 'successful' };
            return new ProviderResult(true, $mapped, $reference, 'Mock airtime requery (' . $mapped . ').', $mapped, ['id' => $reference, 'ident' => 'MOCKAT', 'Status' => $mapped], 200);
        }
        if ($this->token === '') return ProviderResult::failure('GladTidings API token is not configured.', 'unknown');
        $path = rtrim($this->path('gladtidings_airtime_status_path', '/api/topup/'), '/') . '/' . rawurlencode($reference);
        $res = $this->request('GET', $path);
        if (($res['timeout'] ?? false)) return ProviderResult::unknown('Airtime status check timed out.', null, $reference);
        if (!$res['ok']) {
            if (!empty($res['http']) && (int) $res['http'] >= 500) {
                return ProviderResult::unknown($res['error'] ?? 'Airtime status check failed.', 'unknown', $res['http']);
            }
            return ProviderResult::failure($res['error'] ?? 'Airtime status check failed.', 'unknown', $res['http'] ?? null, $reference);
        }
        return $this->normalizeAirtimeTransaction($res['data'] ?? [], $res['http'] ?? 200);
    }

    public function getWalletSummary(): ProviderResult
    {
        if ($this->isMock()) {
            return new ProviderResult(true, 'successful', null, 'Mock wallet summary.', 'mock', ['results' => [], 'balance' => '0.00'], 200);
        }
        if ($this->token === '') return ProviderResult::failure('GladTidings API token is not configured.');
        $res = $this->request('GET', $this->path('gladtidings_wallet_path', '/api/v2/Wallet_summary/'));
        if (!$res['ok']) return ProviderResult::failure($res['error'] ?? 'Wallet check failed.', 'unknown', $res['http'] ?? null);
        return new ProviderResult(true, 'successful', null, 'Wallet summary fetched.', 'ok', $this->sanitizeData($res['data'] ?? []), $res['http']);
    }

    /** Normalize documented GladTidings statuses. */
    public static function mapStatus(?string $raw): string
    {
        $s = strtolower(trim((string) $raw));
        if ($s === '') return 'unknown';
        if (in_array($s, ['successful', 'success', 'completed', 'delivered', 'paid'], true)) return 'successful';
        if (in_array($s, ['pending', 'processing', 'initiated', 'queued', 'in progress', 'onhold'], true)) return 'pending';
        if (in_array($s, ['failed', 'failure', 'declined', 'rejected', 'cancelled', 'canceled'], true)) return 'failed';
        if (in_array($s, ['reversed', 'refunded', 'refund'], true)) return 'reversed';
        return 'unknown';
    }

    private function normalizeTransaction(array $data, ?int $http): ProviderResult
    {
        $rawStatus = $data['Status'] ?? $data['status'] ?? null;
        $status = self::mapStatus(is_scalar($rawStatus) ? (string) $rawStatus : null);
        $ident = $data['ident'] ?? $data['reference'] ?? $data['transaction_id'] ?? null;
        $ident = is_scalar($ident) ? (string) $ident : null;
        $message = (string) ($data['api_response'] ?? $data['message'] ?? $data['detail'] ?? '');
        $message = trim(preg_replace('/\s+/', ' ', strip_tags($message)) ?? '');
        $safeMessage = match ($status) {
            'successful' => 'Provider confirmed the data purchase was successful.',
            'pending' => 'Provider reports the order is still processing.',
            'failed' => 'Provider reported the purchase failed.',
            'reversed' => 'Provider reversed the transaction.',
            default => 'Provider returned an unrecognised status; order needs review.',
        };
        $success = in_array($status, ['successful', 'pending'], true);
        return new ProviderResult($success, $status, $ident, $safeMessage, is_scalar($rawStatus) ? (string) $rawStatus : null, $this->sanitizeData($data), $http);
    }

    /** Normalize an airtime top-up response (POST /api/topup/ or GET /api/topup/{id}). */
    private function normalizeAirtimeTransaction(array $data, ?int $http): ProviderResult
    {
        $rawStatus = $data['Status'] ?? $data['status'] ?? null;
        $status = self::mapStatus(is_scalar($rawStatus) ? (string) $rawStatus : null);
        // Verified GET /api/topup/{id} uses the numeric transaction id.
        $id = $data['id'] ?? $data['ident'] ?? $data['reference'] ?? null;
        $ident = is_scalar($id) ? (string) $id : null;
        $safeMessage = match ($status) {
            'successful' => 'Provider confirmed the airtime recharge was successful.',
            'pending' => 'Provider reports the airtime recharge is still processing.',
            'failed' => 'Provider reported the airtime recharge failed.',
            'reversed' => 'Provider reversed the airtime transaction.',
            default => 'Provider returned an unrecognised airtime status; order needs review.',
        };
        $success = in_array($status, ['successful', 'pending'], true);
        return new ProviderResult($success, $status, $ident, $safeMessage, is_scalar($rawStatus) ? (string) $rawStatus : null, $this->sanitizeData($data), $http);
    }

    /** Remove anything that could be sensitive from provider payloads before storing/logging. */
    private function sanitizeData(array $data, int $depth = 0): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $key = strtolower((string) $k);
            if ($depth > 4) continue;
            if (in_array($key, ['client_ip', 'authorization', 'token', 'api_key'], true)) continue;
            if (is_array($v)) $out[$k] = $this->sanitizeData($v, $depth + 1);
            elseif (is_scalar($v) || $v === null) $out[$k] = $v;
        }
        return $out;
    }

    /**
     * Perform an HTTP request. Returns ['ok'=>bool,'data'=>array,'http'=>?int,'error'=>?string,'timeout'=>bool,'duration_ms'=>int].
     */
    private function request(string $method, string $path, ?array $body = null, bool $withAuth = true): array
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        $started = microtime(true);
        $headers = ['Accept: application/json'];
        if ($withAuth) $headers[] = $this->authHeader();
        if ($method !== 'GET') $headers[] = 'Content-Type: application/json';
        $payload = $method !== 'GET' ? json_encode($body ?? [], JSON_UNESCAPED_SLASHES) : null;
        $duration = 0;
        $http = 0;
        $raw = false;
        $errno = 0;
        $error = '';
        if ($this->transport !== null) {
            $resp = ($this->transport)($method, $url, $headers, $payload, $this->timeout);
            $raw = $resp['raw'] ?? false;
            $http = (int) ($resp['http'] ?? 0);
            $errno = (int) ($resp['errno'] ?? 0);
            $error = (string) ($resp['error'] ?? '');
            $duration = (int) round((microtime(true) - $started) * 1000);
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
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            curl_close($ch);
            $duration = (int) round((microtime(true) - $started) * 1000);
        }
        $timeout = $errno === CURLE_OPERATION_TIMEDOUT || $errno === CURLE_COULDNT_CONNECT;
        $context = ['provider' => 'gladtidings', 'method' => $method, 'path' => $path, 'http' => $http, 'duration_ms' => $duration, 'errno' => $errno];
        if ($raw === false || $error !== '') {
            Logger::warning('Provider transport error', $context + ['error' => $error]);
            return ['ok' => false, 'data' => [], 'http' => $http ?: null, 'error' => $timeout ? 'Provider did not respond in time.' : 'Provider is currently unreachable.', 'timeout' => $errno === CURLE_OPERATION_TIMEDOUT, 'duration_ms' => $duration];
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            Logger::warning('Provider returned non-JSON', $context + ['body_preview' => substr((string) $raw, 0, 200)]);
            return ['ok' => false, 'data' => [], 'http' => $http ?: null, 'error' => 'Provider returned an unexpected response.', 'timeout' => false, 'duration_ms' => $duration];
        }
        if ($http < 200 || $http >= 300) {
            $msg = $decoded['message'] ?? $decoded['detail'] ?? $decoded['error'] ?? null;
            if (is_array($msg)) $msg = json_encode($msg);
            $msg = is_scalar($msg) ? (string) $msg : 'Provider request failed.';
            Logger::warning('Provider HTTP error', $context + ['provider_message' => substr($msg, 0, 300)]);
            return ['ok' => false, 'data' => $decoded, 'http' => $http, 'error' => $msg, 'timeout' => false, 'duration_ms' => $duration];
        }
        Logger::info('Provider response', $context + ['raw_status' => $decoded['Status'] ?? $decoded['status'] ?? null]);
        return ['ok' => true, 'data' => $decoded, 'http' => $http, 'error' => null, 'timeout' => false, 'duration_ms' => $duration];
    }

    private static function mockPlans(): array
    {
        return [[
            'name' => 'MTN',
            'items' => [[
                'id' => 265, 'dataplan_id' => '265', 'network' => 1, 'plan_type' => 'MTN AWOOF',
                'plan_network' => 'MTN', 'month_validate' => '1DAY', 'plan' => '10GB',
                'plan_amount' => '300.0', 'api_price' => 250, 'Affilliate_price' => 250,
                'TopUser_price' => 250, 'superuser_price' => 250,
            ]],
        ]];
    }

    private static function mockAirtimePercentages(): array
    {
        return [
            ['name' => 'MTN', 'items' => [['network' => 1, 'network_name' => 'MTN', 'percent' => 97.0, 'api_percent' => 97.0]]],
            ['name' => 'GLO', 'items' => [['network' => 2, 'network_name' => 'GLO', 'percent' => 93.0, 'api_percent' => 90.0]]],
            ['name' => 'AIRTEL', 'items' => [['network' => 3, 'network_name' => 'AIRTEL', 'percent' => 98.0, 'api_percent' => 98.0]]],
            ['name' => '9MOBILE', 'items' => [['network' => 6, 'network_name' => '9MOBILE', 'percent' => 96.5, 'api_percent' => 96.5]]],
        ];
    }
}
