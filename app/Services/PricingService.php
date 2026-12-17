<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Money;
use App\Support\Audit;

final class PricingService
{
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
