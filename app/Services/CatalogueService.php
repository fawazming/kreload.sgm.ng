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
        $upsert = self::planUpsertStatement($pdo);
        $count = 0;
        $skip = 0;
        Database::transaction(function () use ($groups, $upsert, $featured, $source, $now, &$count, &$skip) {
            foreach ($groups as $group) {
                if (!is_array($group)) continue;
                $groupName = strtoupper(trim((string) ($group['name'] ?? '')));
                foreach (($group['items'] ?? []) as $item) {
                    if (!is_array($item)) continue;
                    $row = self::buildPlanRow($item, $groupName, $source, $featured, $count);
                    if ($row === null) { $skip++; continue; }
                    self::executePlanUpsert($upsert, $row, $now);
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

    /**
     * Parse comma/whitespace-separated provider plan codes/IDs.
     *
     * @return array{ids:array<int,string>,invalid:array<int,string>}
     */
    public static function parsePlanIds(string $raw): array
    {
        $tokens = preg_split('/[\s,]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $ids = [];
        $invalid = [];
        foreach ($tokens as $token) {
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,39}$/', $token)) {
                $invalid[$token] = $token;
                continue;
            }
            $ids[$token] = $token;
        }
        return ['ids' => array_values($ids), 'invalid' => array_values($invalid)];
    }

    /**
     * Import or refresh only the provider plans matching the given comma-separated codes/IDs.
     *
     * @return array{ok:bool,message:string,count:int,imported?:array<int,string>,missing?:array<int,string>}
     */
    public static function importPlanIds(string $raw, ?GladTidingsProvider $provider = null, ?string $category = null): array
    {
        if (strlen($raw) > 20000) {
            return ['ok' => false, 'message' => 'Plan upload list is too long. Please upload at most 500 plan codes at a time.', 'count' => 0, 'imported' => [], 'missing' => []];
        }
        $parsed = self::parsePlanIds($raw);
        if ($parsed['invalid']) {
            $sample = implode(', ', array_slice($parsed['invalid'], 0, 10));
            return ['ok' => false, 'message' => 'Invalid plan code(s): ' . $sample . '. Use letters, numbers, dots, dashes or underscores separated by commas.', 'count' => 0, 'imported' => [], 'missing' => []];
        }
        $ids = $parsed['ids'];
        if (!$ids) {
            return ['ok' => false, 'message' => 'Enter at least one plan code or ID separated by commas.', 'count' => 0, 'imported' => [], 'missing' => []];
        }
        if (count($ids) > 500) {
            return ['ok' => false, 'message' => 'Too many plan codes in one upload (maximum 500).', 'count' => 0, 'imported' => [], 'missing' => []];
        }
        $provider = $provider ?? self::provider();
        $result = $provider->getDataPlans();
        if (!$result->success) {
            $msg = 'Plan upload failed: ' . ($result->message ?: 'could not load the provider catalogue.');
            self::logSync('failed', $msg, 0);
            return ['ok' => false, 'message' => $msg, 'count' => 0, 'imported' => [], 'missing' => $ids];
        }

        $wanted = array_fill_keys($ids, true);
        $featured = array_filter(array_map('trim', explode(',', (string) \App\Support\Settings::get('featured_plan_ids', '265'))));
        $source = (string) \App\Support\Settings::get('provider_price_source', 'api_price');
        $rows = [];
        $order = 0;
        foreach (($result->data['data_plans'] ?? []) as $group) {
            if (!is_array($group)) continue;
            $groupName = strtoupper(trim((string) ($group['name'] ?? '')));
            foreach (($group['items'] ?? []) as $item) {
                if (!is_array($item)) continue;
                $row = self::buildPlanRow($item, $groupName, $source, $featured, $order);
                $order++;
                if ($row === null) continue;
                if (!isset($wanted[$row['provider_plan_id']])) continue;
                $rows[$row['provider_plan_id']] = $row;
            }
        }

        if (!$rows) {
            $msg = 'No plans matched those IDs in the provider catalogue.';
            self::logSync('failed', $msg, 0);
            return ['ok' => false, 'message' => $msg, 'count' => 0, 'imported' => [], 'missing' => $ids];
        }

        $now = Database::now();
        $categoryOverride = $category !== null && trim($category) !== '' ? self::normalizeCategory($category) : null;
        Database::transaction(function () use ($rows, $now, $categoryOverride) {
            $upsert = self::planUpsertStatement(Database::pdo());
            foreach ($rows as $row) self::executePlanUpsert($upsert, $row, $now);
            if ($categoryOverride !== null) {
                $catStmt = Database::pdo()->prepare('UPDATE data_plans SET category = ?, updated_at = ? WHERE provider_plan_id = ?');
                foreach (array_keys($rows) as $providerPlanId) {
                    $catStmt->execute([$categoryOverride, $now, (string) $providerPlanId]);
                }
            }
        });
        PricingService::recalculateAll();

        $imported = array_map('strval', array_keys($rows));
        $missing = array_values(array_diff($ids, $imported));
        $msg = 'Uploaded ' . count($imported) . ' plan(s): ' . implode(', ', array_slice($imported, 0, 20)) . (count($imported) > 20 ? '…' : '');
        if ($categoryOverride !== null) $msg .= ' into category ' . $categoryOverride;
        if ($missing) $msg .= '. Not found at provider: ' . implode(', ', array_slice($missing, 0, 20)) . (count($missing) > 20 ? '…' : '');
        $msg .= '.';
        self::logSync('success', $msg, count($imported));
        return ['ok' => true, 'message' => $msg, 'count' => count($imported), 'imported' => $imported, 'missing' => $missing];
    }

    /**
     * Delete plans from the local catalogue by row id. Historical orders keep their own snapshots.
     *
     * @param array<int,mixed> $ids
     */
    public static function deletePlans(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $v): bool => $v > 0)));
        if (!$ids) return 0;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::pdo()->prepare("DELETE FROM data_plans WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    /**
     * Bulk-assign a category to selected plan row ids.
     *
     * @param array<int,mixed> $ids
     */
    public static function categorizePlans(array $ids, string $category): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $v): bool => $v > 0)));
        if (!$ids) return 0;
        $category = self::normalizeCategory($category);
        $now = Database::now();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::pdo()->prepare("UPDATE data_plans SET category = ?, updated_at = ? WHERE id IN ($placeholders)");
        $stmt->execute(array_merge([$category, $now], $ids));
        return $stmt->rowCount();
    }

    /** Default suggested categories plus any custom categories already assigned in the catalogue. */
    public static function categories(): array
    {
        $rows = Database::pdo()->query("SELECT DISTINCT category FROM data_plans WHERE TRIM(category) <> '' ORDER BY category COLLATE NOCASE")->fetchAll(\PDO::FETCH_COLUMN);
        $all = array_values(array_unique(array_merge(array_map('strval', $rows), ['Daily', 'Weekly', 'Monthly', 'Awoof', 'General'])));
        usort($all, 'strcasecmp');
        return $all;
    }

    /** Normalize an admin-entered category name; blank resets to General. */
    public static function normalizeCategory(string $value): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($value)) ?? '');
        $clean = function_exists('mb_substr') ? mb_substr($clean, 0, 60, 'UTF-8') : substr($clean, 0, 60);
        return $clean === '' ? 'General' : $clean;
    }

    /** Infer a default category for a provider plan from its type, validity and name. */
    public static function inferCategory(string $planType, string $validity, string $planName = ''): string
    {
        $type = strtoupper($planType);
        $val = strtoupper(preg_replace('/\s+/', ' ', $validity) ?? $validity);
        $name = strtoupper($planName);
        if (str_contains($type, 'AWOOF') || str_contains($name, 'AWOOF')) return 'Awoof';
        if (str_contains($val, 'WEEK') || preg_match('/\b7\s*DAYS?\b/', $val)) return 'Weekly';
        if (str_contains($val, 'MONTH') || preg_match('/\b(28|29|30|31)\s*DAYS?\b/', $val)) return 'Monthly';
        if (str_contains($val, 'DAY') || str_contains($val, '24H')) return 'Daily';
        return 'General';
    }

    /** Build a normalized data_plans row from a provider catalogue item, or null if unusable. */
    private static function buildPlanRow(array $item, string $groupName, string $source, array $featured, int $fallbackOrder): ?array
    {
        $planId = trim((string) ($item['dataplan_id'] ?? $item['id'] ?? ''));
        if ($planId === '') return null;
        $networkId = (int) ($item['network'] ?? 0);
        $networkName = strtoupper(trim((string) ($item['plan_network'] ?? $groupName)));
        if ($networkId === 0) $networkId = self::networkIdFromName($networkName);
        // Provider price: configurable source, falls back to base plan_amount.
        $providerNaira = $item[$source] ?? null;
        if (!is_numeric($providerNaira) || (float) $providerNaira <= 0) $providerNaira = $item['plan_amount'] ?? 0;
        $providerKobo = Money::nairaToKobo($providerNaira);
        if ($providerKobo <= 0) return null;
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
        return [
            'provider_plan_id' => $planId,
            'network_id' => $networkId,
            'network_name' => $networkName,
            'plan_type' => $planType,
            'plan_name' => $planName,
            'allowance' => $allowance,
            'validity' => $validity,
            'provider_price_kobo' => $providerKobo,
            'retail_price_kobo' => PricingService::retailPrice($dummy),
            'featured' => in_array($planId, $featured, true) ? 1 : 0,
            'category' => self::inferCategory($planType, $validity, $planName),
            'sort_order' => (int) ($item['id'] ?? $fallbackOrder),
            'raw_json' => json_encode($raw, JSON_UNESCAPED_SLASHES),
        ];
    }

    private static function planUpsertStatement(\PDO $pdo): \PDOStatement
    {
        return $pdo->prepare('INSERT INTO data_plans
            (provider_plan_id, network_id, network_name, plan_type, plan_name, allowance, validity, provider_price_kobo, retail_price_kobo, active, featured, category, sort_order, raw_json, last_synced_at, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?)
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
    }

    private static function executePlanUpsert(\PDOStatement $upsert, array $row, string $now): void
    {
        $upsert->execute([
            $row['provider_plan_id'], $row['network_id'], $row['network_name'], $row['plan_type'], $row['plan_name'],
            $row['allowance'], $row['validity'], $row['provider_price_kobo'], $row['retail_price_kobo'],
            $row['featured'], $row['category'], $row['sort_order'], $row['raw_json'], $now, $now, $now,
        ]);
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
                (provider_plan_id, network_id, network_name, plan_type, plan_name, allowance, validity, provider_price_kobo, retail_price_kobo, active, featured, category, sort_order, raw_json, last_synced_at, created_at, updated_at)
                VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, 1, 1, ?, 265, ?, ?, ?, ?)');
            $raw = [
                'id' => 265, 'dataplan_id' => '265', 'network' => 1, 'plan_type' => 'MTN AWOOF',
                'plan_network' => 'MTN', 'month_validate' => '1DAY', 'plan' => '10GB',
                'plan_amount' => Money::toNairaString($baseKobo), 'api_price' => Money::toNairaString($providerKobo),
                'source' => 'verified public catalogue / launch seed',
            ];
            $ins->execute(['265', 'MTN', 'MTN AWOOF', 'MTN 10GB — AWOOF', '10GB', '1 Day', $providerKobo, $retail, 'Awoof', json_encode($raw, JSON_UNESCAPED_SLASHES), $now, $now, $now]);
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
