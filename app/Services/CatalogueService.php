<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Money;
use App\Services\Provider\GladTidingsProvider;

final class CatalogueService
{
    public static function provider(): GladTidingsProvider
    {
        return new GladTidingsProvider();
    }

    /** @return array{ok:bool,message:string,count:int} */
    public static function sync(): array
    {
        $provider = self::provider();
        $result = $provider->getDataPlans();
        if (!$result->success) {
            $msg = $result->message ?: 'Catalogue refresh failed. Last known catalogue kept.';
            self::logSync('failed', $msg, 0);
            Logger::warning('Catalogue sync failed', ['message' => $msg]);
            return ['ok' => false, 'message' => $msg, 'count' => 0];
        }
        $groups = $result->data['data_plans'] ?? [];
        $pdo = Database::pdo();
        $featured = array_filter(array_map('trim', explode(',', (string) \App\Support\Settings::get('featured_plan_ids', '265'))));
        $source = (string) \App\Support\Settings::get('provider_price_source', 'api_price');
        $now = Database::now();
        $upsert = $pdo->prepare('INSERT INTO data_plans
            (provider_plan_id, network_id, network_name, plan_type, plan_name, allowance, validity, provider_price_kobo, retail_price_kobo, active, featured, sort_order, raw_json, last_synced_at, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(provider_plan_id) DO UPDATE SET
                network_id = excluded.network_id,
                network_name = excluded.network_name,
                plan_type = excluded.plan_type,
                plan_name = excluded.plan_name,
                allowance = excluded.allowance,
                validity = excluded.validity,
                provider_price_kobo = excluded.provider_price_kobo,
                retail_price_kobo = excluded.retail_price_kobo,
                featured = excluded.featured,
                raw_json = excluded.raw_json,
                last_synced_at = excluded.last_synced_at,
                updated_at = excluded.updated_at');
        $count = 0;
        $skip = 0;
        Database::transaction(function () use ($groups, $upsert, $featured, $source, $now, &$count, &$skip) {
            foreach ($groups as $group) {
                if (!is_array($group)) continue;
                $groupName = strtoupper(trim((string) ($group['name'] ?? '')));
                foreach (($group['items'] ?? []) as $item) {
                    if (!is_array($item)) continue;
                    $planId = (string) ($item['dataplan_id'] ?? $item['id'] ?? '');
                    if ($planId === '') { $skip++; continue; }
                    $networkId = (int) ($item['network'] ?? 0);
                    $networkName = strtoupper(trim((string) ($item['plan_network'] ?? $groupName)));
                    if ($networkId === 0) $networkId = self::networkIdFromName($networkName);
                    // Provider price: configurable source, falls back to base plan_amount.
                    $providerNaira = $item[$source] ?? null;
                    if (!is_numeric($providerNaira) || (float) $providerNaira <= 0) $providerNaira = $item['plan_amount'] ?? 0;
                    $providerKobo = Money::nairaToKobo($providerNaira);
                    if ($providerKobo <= 0) { $skip++; continue; }
                    $allowance = trim((string) ($item['plan'] ?? ''));
                    $validity = trim((string) ($item['month_validate'] ?? $item['validity'] ?? ''));
                    $planType = trim((string) ($item['plan_type'] ?? ''));
                    $planName = trim($networkName . ' ' . $allowance . ($planType !== '' ? ' — ' . $planType : ''));
                    $raw = $item;
                    unset($raw['client_ip']);
                    $dummy = [
                        'provider_price_kobo' => $providerKobo,
                        'fixed_price_kobo' => null,
                        'markup_percent' => null,
                        'network_id' => $networkId,
                    ];
                    $retail = PricingService::retailPrice($dummy);
                    $upsert->execute([
                        $planId, $networkId, $networkName, $planType, $planName, $allowance, $validity,
                        $providerKobo, $retail, in_array($planId, $featured, true) ? 1 : 0,
                        (int) ($item['id'] ?? $count),
                        json_encode($raw, JSON_UNESCAPED_SLASHES), $now, $now, $now,
                    ]);
                    $count++;
                }
            }
        });
        // Recalculate retail prices with existing per-plan overrides preserved.
        PricingService::recalculateAll();
        self::applyPlanOverridesAfterSync();
        $airtimeCount = self::syncAirtimeNetworks($result->data['airtime_percentages'] ?? []);
        $msg = "Catalogue synced: {$count} plans imported" . ($skip ? ", {$skip} skipped" : '') . ($airtimeCount > 0 ? ", {$airtimeCount} airtime networks updated" : '') . '.';
        self::logSync('success', $msg, $count);
        return ['ok' => true, 'message' => $msg, 'count' => $count];
    }

    /** Cache verified airtime cost rates from the public /api/services/ airtime_percentages list. */
    private static function syncAirtimeNetworks(mixed $groups): int
    {
        if (!is_array($groups) || !$groups) return 0;
        $pdo = Database::pdo();
        $now = Database::now();
        $upsert = $pdo->prepare('INSERT INTO airtime_networks
            (network_id, network_name, api_percent, raw_json, last_synced_at, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(network_id) DO UPDATE SET
                network_name = excluded.network_name,
                api_percent = excluded.api_percent,
                raw_json = excluded.raw_json,
                last_synced_at = excluded.last_synced_at,
                updated_at = excluded.updated_at');
        $count = 0;
        Database::transaction(function () use ($groups, $upsert, $now, &$count) {
            foreach ($groups as $group) {
                if (!is_array($group)) continue;
                $groupName = strtoupper(trim((string) ($group['name'] ?? '')));
                foreach (($group['items'] ?? []) as $item) {
                    if (!is_array($item)) continue;
                    $networkId = (int) ($item['network'] ?? 0);
                    $networkName = strtoupper(trim((string) ($item['network_name'] ?? $groupName)));
                    if ($networkId <= 0 || $networkName === '') continue;
                    $rate = $item['api_percent'] ?? $item['percent'] ?? 0;
                    $apiPercent = is_numeric($rate) ? max(0.0, min(100.0, (float) $rate)) : 0.0;
                    $raw = $item;
                    unset($raw['client_ip']);
                    $upsert->execute([$networkId, $networkName, $apiPercent, json_encode($raw, JSON_UNESCAPED_SLASHES), $now, $now, $now]);
                    $count++;
                }
            }
        });
        return $count;
    }

    /** After sync, re-apply existing plan overrides that were reset by upsert logic. */
    private static function applyPlanOverridesAfterSync(): void
    {
        // Upsert never touches markup_percent/fixed_price_kobo, so they're preserved.
        // Recompute each plan's retail price honoring those overrides.
        PricingService::recalculateAll();
    }

    /** Ensure launch plan MTN DATA 10GB (plan ID 265) exists even without API credentials. */
    public static function seedLaunchPlan(): array
    {
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM data_plans WHERE provider_plan_id = ?');
        $s->execute(['265']);
        $existing = $s->fetch();
        $now = Database::now();

        $providerKobo = 25000; // live api_price from GladTidings /api/services/ (fallback: base ₦300 = 30000 kobo)
        $baseKobo = 30000;
        try {
            $res = self::provider()->getDataPlans();
            if ($res->success) {
                foreach (($res->data['data_plans'] ?? []) as $group) {
                    foreach (($group['items'] ?? []) as $item) {
                        if ((string) ($item['dataplan_id'] ?? $item['id'] ?? '') === '265') {
                            $api = $item['api_price'] ?? $item['plan_amount'] ?? null;
                            if (is_numeric($api) && (float) $api > 0) $providerKobo = Money::nairaToKobo($api);
                            if (is_numeric($item['plan_amount'] ?? null)) $baseKobo = Money::nairaToKobo($item['plan_amount']);
                            break 2;
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Fallback constants above are retained.
        }

        if (!$existing) {
            $plan = [
                'network_id' => 1, 'network_name' => 'MTN', 'provider_price_kobo' => $providerKobo,
                'fixed_price_kobo' => null, 'markup_percent' => null,
            ];
            $retail = PricingService::retailPrice($plan);
            $ins = $pdo->prepare('INSERT INTO data_plans
                (provider_plan_id, network_id, network_name, plan_type, plan_name, allowance, validity, provider_price_kobo, retail_price_kobo, active, featured, sort_order, raw_json, last_synced_at, created_at, updated_at)
                VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, 1, 1, 265, ?, ?, ?, ?)');
            $raw = [
                'id' => 265, 'dataplan_id' => '265', 'network' => 1, 'plan_type' => 'MTN AWOOF',
                'plan_network' => 'MTN', 'month_validate' => '1DAY', 'plan' => '10GB',
                'plan_amount' => Money::toNairaString($baseKobo), 'api_price' => Money::toNairaString($providerKobo),
                'source' => 'verified public catalogue / launch seed',
            ];
            $ins->execute(['265', 'MTN', 'MTN AWOOF', 'MTN 10GB — AWOOF', '10GB', '1 Day', $providerKobo, $retail, json_encode($raw, JSON_UNESCAPED_SLASHES), $now, $now, $now]);
            $s->execute(['265']);
            $existing = $s->fetch();
        } else {
            // Ensure featured flag stays on for launch plan.
            $pdo->prepare('UPDATE data_plans SET featured = 1, updated_at = ? WHERE provider_plan_id = ?')->execute([$now, '265']);
        }
        return $existing;
    }

    public static function networkIdFromName(string $name): int
    {
        return match (strtoupper(trim($name))) {
            'MTN' => 1, 'AIRTEL' => 2, 'GLO' => 3, '9MOBILE', 'ETISALAT' => 4, default => 0,
        };
    }

    public static function networkName(int $id): string
    {
        return match ($id) { 1 => 'MTN', 2 => 'Airtel', 3 => 'Glo', 4 => '9mobile', default => 'Unknown' };
    }

    public static function logSync(string $status, string $message, int $count): void
    {
        try {
            $s = Database::pdo()->prepare('INSERT INTO catalogue_sync_logs (status, message, plans_count, created_at) VALUES (?, ?, ?, ?)');
            $s->execute([$status, $message, $count, Database::now()]);
        } catch (\Throwable) {}
    }

    public static function lastSuccessfulSync(): ?array
    {
        $r = Database::pdo()->query("SELECT * FROM catalogue_sync_logs WHERE status = 'success' ORDER BY id DESC LIMIT 1")->fetch();
        return $r ?: null;
    }

    public static function lastSync(): ?array
    {
        $r = Database::pdo()->query('SELECT * FROM catalogue_sync_logs ORDER BY id DESC LIMIT 1')->fetch();
        return $r ?: null;
    }
}
