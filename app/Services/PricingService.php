<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Money;
use App\Support\Audit;
use App\Support\Settings;

final class PricingService
{
    /** @return array<int, array{network_id:int, network_name:string, api_percent:float, last_synced_at:?string}> */
    public static function airtimeNetworks(): array
    {
        $fallback = [
            1 => ['network_id' => 1, 'network_name' => 'MTN', 'api_percent' => 97.0, 'last_synced_at' => null],
            2 => ['network_id' => 2, 'network_name' => 'GLO', 'api_percent' => 90.0, 'last_synced_at' => null],
            3 => ['network_id' => 3, 'network_name' => 'AIRTEL', 'api_percent' => 98.0, 'last_synced_at' => null],
            6 => ['network_id' => 6, 'network_name' => '9MOBILE', 'api_percent' => 96.5, 'last_synced_at' => null],
        ];
        try {
            $rows = Database::pdo()->query('SELECT network_id, network_name, api_percent, last_synced_at FROM airtime_networks ORDER BY network_id ASC')->fetchAll();
        } catch (\Throwable) {
            return $fallback;
        }
        if (!$rows) return $fallback;
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['network_id'];
            if ($id <= 0) continue;
            $out[$id] = [
                'network_id' => $id,
                'network_name' => strtoupper(trim((string) $row['network_name'])),
                'api_percent' => (float) $row['api_percent'],
                'last_synced_at' => $row['last_synced_at'] !== null ? (string) $row['last_synced_at'] : null,
            ];
        }
        return $out ?: $fallback;
    }

    /** @return array<int,int> */
    public static function enabledAirtimeNetworks(): array
    {
        return array_map('intval', array_filter(explode(',', (string) Settings::get('airtime_enabled_networks', '1,2,3,6')), static fn($v) => $v !== ''));
    }

    public static function airtimeDiscountLabel(?string $type = null, mixed $value = null): string
    {
        $type = $type ?? (string) Settings::get('airtime_discount_type', 'flat');
        $value = $value ?? Settings::get('airtime_discount_value', '1');
        if ($type === 'percent') {
            $p = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
            return ($p === '' ? '0' : $p) . '% off';
        }
        $kobo = Money::toKobo((string) $value) ?? 100;
        return Money::format($kobo) . ' off';
    }

    /**
     * Quote an airtime recharge in integer kobo.
     * Customer charge = face value minus configured discount (flat Naira or percent), minimum ₦1.
     * @return array{face_value_kobo:int, discount_kobo:int, charge_kobo:int, provider_cost_kobo:int, margin_kobo:int, discount_type:string, discount_value:string, discount_label:string, provider_percent:float}
     */
    public static function airtimeQuote(int $faceValueKobo, int $networkId): array
    {
        $face = max(0, $faceValueKobo);
        $type = (string) Settings::get('airtime_discount_type', 'flat') === 'percent' ? 'percent' : 'flat';
        $rawValue = (string) Settings::get('airtime_discount_value', '1');
        if ($type === 'percent') {
            $percent = is_numeric($rawValue) ? max(0.0, min(100.0, (float) $rawValue)) : 0.0;
            $bps = (int) round($percent * 100);
            $discount = intdiv($face * $bps, 10000);
        } else {
            $discount = Money::toKobo($rawValue) ?? 100;
            if ($discount < 0) $discount = 0;
        }
        $discount = min($face, $discount);
        $charge = max(100, $face - $discount);
        $appliedDiscount = $face - $charge;

        $network = self::airtimeNetworks()[$networkId] ?? null;
        $apiPercent = $network ? max(0.0, min(100.0, (float) $network['api_percent'])) : 0.0;
        $rateBps = (int) round($apiPercent * 100);
        $providerCost = $face > 0 && $rateBps > 0 ? intdiv($face * $rateBps + 5000, 10000) : 0;

        return [
            'face_value_kobo' => $face,
            'discount_kobo' => $appliedDiscount,
            'charge_kobo' => $charge,
            'provider_cost_kobo' => $providerCost,
            'margin_kobo' => $charge - $providerCost,
            'discount_type' => $type,
            'discount_value' => $rawValue,
            'discount_label' => self::airtimeDiscountLabel($type, $rawValue),
            'provider_percent' => $apiPercent,
        ];
    }

    /** Validate and persist airtime recharge configuration. */
    public static function saveAirtimeSettings(int $actorId, array $input): array
    {
        $type = ($input['airtime_discount_type'] ?? 'flat') === 'percent' ? 'percent' : 'flat';
        $rawValue = trim((string) ($input['airtime_discount_value'] ?? ''));
        if ($type === 'flat') {
            $valueKobo = Money::toKobo($rawValue);
            if ($valueKobo === null || $valueKobo < 0) {
                throw new \InvalidArgumentException('Flat airtime discount must be a valid Naira amount (0 or more).');
            }
            if ($valueKobo > 100000000) {
                throw new \InvalidArgumentException('Flat airtime discount is too large.');
            }
            $value = rtrim(rtrim(Money::toNairaString($valueKobo), '0'), '.');
            if ($value === '') $value = '0';
        } else {
            if (!is_numeric($rawValue) || (float) $rawValue < 0 || (float) $rawValue > 100) {
                throw new \InvalidArgumentException('Percentage airtime discount must be between 0 and 100.');
            }
            $value = rtrim(rtrim(number_format((float) $rawValue, 2, '.', ''), '0'), '.');
            if ($value === '') $value = '0';
        }

        $minKobo = Money::toKobo((string) ($input['airtime_min_naira'] ?? '50'));
        $maxKobo = Money::toKobo((string) ($input['airtime_max_naira'] ?? '50000'));
        $defaultKobo = Money::toKobo((string) ($input['airtime_default_naira'] ?? '100'));
        if ($minKobo === null || $minKobo < 100) throw new \InvalidArgumentException('Minimum airtime recharge must be at least ₦1.');
        if ($maxKobo === null || $maxKobo < $minKobo) throw new \InvalidArgumentException('Maximum airtime recharge must be greater than or equal to the minimum.');
        if ($maxKobo > 100000000) throw new \InvalidArgumentException('Maximum airtime recharge is too large.');
        if ($defaultKobo === null || $defaultKobo < $minKobo || $defaultKobo > $maxKobo) {
            throw new \InvalidArgumentException('Default airtime amount must be within the minimum and maximum range.');
        }

        $available = array_keys(self::airtimeNetworks());
        $requested = array_map('intval', (array) ($input['airtime_networks'] ?? []));
        $networks = array_values(array_intersect($available, $requested));
        if (!$networks) throw new \InvalidArgumentException('Select at least one airtime network.');
        sort($networks);

        $pairs = [
            'airtime_enabled' => (!empty($input['airtime_enabled']) && $input['airtime_enabled'] !== '0') ? '1' : '0',
            'airtime_discount_type' => $type,
            'airtime_discount_value' => $value,
            'airtime_min_naira' => rtrim(rtrim(Money::toNairaString($minKobo), '0'), '.'),
            'airtime_max_naira' => rtrim(rtrim(Money::toNairaString($maxKobo), '0'), '.'),
            'airtime_default_naira' => rtrim(rtrim(Money::toNairaString($defaultKobo), '0'), '.'),
            'airtime_enabled_networks' => implode(',', $networks),
        ];
        $before = [];
        $after = [];
        foreach ($pairs as $k => $v) {
            $before[$k] = Settings::get($k);
            $after[$k] = $v;
        }
        Settings::setMany($pairs);
        Audit::log($actorId, 'pricing.airtime_settings', 'settings', 'airtime', $before, $after);
        return $pairs;
    }

    public static function globalMarkupPercent(): float
    {
        return (float) \App\Support\Settings::get('global_markup_percent', 10);
    }

    /** @return array<int,float> network_id => percent */
    public static function networkMarkups(): array
    {
        $raw = json_decode((string) \App\Support\Settings::get('network_markups', '{}'), true);
        $out = [];
        if (is_array($raw)) {
            foreach ($raw as $k => $v) {
                if (is_numeric($k) && is_numeric($v)) $out[(int) $k] = (float) $v;
            }
        }
        return $out;
    }

    /**
     * Retail price precedence: plan fixed price > plan markup % > network markup % > global markup %.
     */
    public static function retailPrice(array $plan): int
    {
        $provider = (int) $plan['provider_price_kobo'];
        if (!empty($plan['fixed_price_kobo'])) return (int) $plan['fixed_price_kobo'];
        $percent = self::globalMarkupPercent();
        if (isset($plan['markup_percent']) && $plan['markup_percent'] !== null && $plan['markup_percent'] !== '') {
            $percent = (float) $plan['markup_percent'];
        } else {
            $networkMarkups = self::networkMarkups();
            if (isset($networkMarkups[(int) $plan['network_id']])) $percent = $networkMarkups[(int) $plan['network_id']];
        }
        return max(100, Money::addPercent($provider, $percent));
    }

    public static function recalculateAll(): int
    {
        $pdo = Database::pdo();
        $plans = $pdo->query('SELECT * FROM data_plans')->fetchAll();
        $upd = $pdo->prepare('UPDATE data_plans SET retail_price_kobo = ?, updated_at = ? WHERE id = ?');
        $now = Database::now();
        $count = 0;
        Database::transaction(function () use ($plans, $upd, $now, &$count) {
            foreach ($plans as $plan) {
                $price = self::retailPrice($plan);
                $upd->execute([$price, $now, (int) $plan['id']]);
                $count++;
            }
        });
        return $count;
    }

    public static function setGlobalPercent(int $actorId, string $percent): void
    {
        if (!is_numeric($percent) || (float) $percent < 0 || (float) $percent > 1000) {
            throw new \InvalidArgumentException('Markup percentage must be between 0 and 1000.');
        }
        $before = \App\Support\Settings::get('global_markup_percent', '10');
        \App\Support\Settings::set('global_markup_percent', (string) (float) $percent);
        $n = self::recalculateAll();
        Audit::log($actorId, 'pricing.global_markup', 'settings', 'global_markup_percent', ['percent' => $before], ['percent' => $percent, 'plans_recalculated' => $n]);
    }

    public static function setNetworkPercent(int $actorId, int $networkId, ?string $percent): void
    {
        $markups = self::networkMarkups();
        $before = $markups[$networkId] ?? null;
        $new = null;
        if ($percent !== null && trim($percent) !== '') {
            if (!is_numeric($percent) || (float) $percent < 0 || (float) $percent > 1000) {
                throw new \InvalidArgumentException('Markup percentage must be between 0 and 1000.');
            }
            $new = (float) $percent;
            $markups[$networkId] = $new;
        } else {
            unset($markups[$networkId]);
        }
        \App\Support\Settings::set('network_markups', json_encode($markups));
        self::recalculateAll();
        Audit::log($actorId, 'pricing.network_markup', 'network', (string) $networkId, ['percent' => $before], ['percent' => $new]);
    }

    public static function updatePlanPricing(int $actorId, int $planRowId, ?string $markupPercent, ?string $fixedNaira): void
    {
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM data_plans WHERE id = ?');
        $s->execute([$planRowId]);
        $plan = $s->fetch();
        if (!$plan) throw new \RuntimeException('Plan not found.');
        $markup = null;
        if ($markupPercent !== null && trim($markupPercent) !== '') {
            if (!is_numeric($markupPercent) || (float) $markupPercent < 0 || (float) $markupPercent > 1000) {
                throw new \InvalidArgumentException('Plan markup percentage is invalid.');
            }
            $markup = (float) $markupPercent;
        }
        $fixed = null;
        if ($fixedNaira !== null && trim($fixedNaira) !== '') {
            $fixed = Money::toKobo($fixedNaira);
            if ($fixed === null || $fixed <= 0) throw new \InvalidArgumentException('Fixed retail price is invalid.');
        }
        $updated = $plan;
        $updated['markup_percent'] = $markup;
        $updated['fixed_price_kobo'] = $fixed;
        $retail = self::retailPrice($updated);
        $u = $pdo->prepare('UPDATE data_plans SET markup_percent = ?, fixed_price_kobo = ?, retail_price_kobo = ?, updated_at = ? WHERE id = ?');
        $u->execute([$markup, $fixed, $retail, Database::now(), $planRowId]);
        Audit::log($actorId, 'pricing.plan_update', 'data_plan', (string) $planRowId, [
            'markup_percent' => $plan['markup_percent'], 'fixed_price_kobo' => $plan['fixed_price_kobo'], 'retail_price_kobo' => $plan['retail_price_kobo'],
        ], ['markup_percent' => $markup, 'fixed_price_kobo' => $fixed, 'retail_price_kobo' => $retail]);
    }
}
