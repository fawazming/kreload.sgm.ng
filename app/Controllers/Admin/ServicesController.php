<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Request;
use App\Support\Audit;
use App\Support\Settings;

final class ServicesController extends Controller
{
    public function index(): void
    {
        $this->render('admin/services', [
            'title' => 'Services & policies',
            'enabledNetworks' => array_map('intval', array_filter(explode(',', (string) Settings::get('enabled_networks', '1,2,3,4')))),
        ], 'layouts/admin');
    }

    public function update(): void
    {
        $pairs = [
            'data_enabled' => Request::post('data_enabled') ? '1' : '0',
            'guest_browse' => Request::post('guest_browse') ? '1' : '0',
            'registration_enabled' => Request::post('registration_enabled') ? '1' : '0',
            'maintenance_mode' => Request::post('maintenance_mode') ? '1' : '0',
        ];
        $selected = array_intersect(array_map('intval', (array) Request::post('enabled_networks', [])), [1, 2, 3, 4]);
        $pairs['enabled_networks'] = implode(',', $selected);
        foreach ([
            'catalogue_cache_minutes' => [5, 1440, 360],
            'reconcile_interval_minutes' => [1, 1440, 10],
            'reconcile_max_age_minutes' => [10, 10080, 180],
        ] as $key => [$min, $max, $def]) {
            $val = (int) Request::str($key, (string) $def);
            $pairs[$key] = (string) max($min, min($max, $val));
        }
        foreach (['min_funding_naira' => '100', 'max_funding_naira' => '500000', 'min_purchase_naira' => '0', 'max_purchase_naira' => '0'] as $key => $def) {
            $raw = Request::str($key, $def);
            if (!is_numeric($raw) || (float) $raw < 0) $raw = $def;
            $pairs[$key] = (string) (float) $raw;
        }
        $featured = array_filter(array_map('trim', explode(',', Request::str('featured_plan_ids', '265'))));
        if (!$featured) $featured = ['265'];
        $pairs['featured_plan_ids'] = implode(',', array_map(fn($x) => preg_replace('/[^0-9]/', '', $x), $featured));
        $launch = preg_replace('/[^0-9]/', '', Request::str('launch_plan_id', '265')) ?: '265';
        $pairs['launch_plan_id'] = $launch;

        $before = [];
        $after = [];
        foreach ($pairs as $k => $v) {
            $before[$k] = Settings::get($k);
            $after[$k] = $v;
            if (!in_array($k, ['featured_plan_ids', 'launch_plan_id'], true) || true) Settings::set($k, $v);
        }
        Audit::log(Auth::id(), 'settings.services', 'settings', 'services', $before, $after);
        $this->flash('success', 'Service availability and purchase policies updated.');
        $this->redirect('/admin/services');
    }
}
