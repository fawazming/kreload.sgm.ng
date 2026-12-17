<?php
// Central theme + brand tokens. Colours may be overridden from Admin → Site Settings
// (stored in the settings table) but these are the safe defaults.
return [
    'brand' => [
        'ink' => '#191917',
        'lime' => '#C4F241',
        'paper' => '#FBFAF6',
        'cream' => '#F3FDD9',
        'muted' => '#77786F',
        'border' => '#E7E8DF',
        'radius_card' => '16px',
        'danger' => '#B42318',
        'success' => '#176B3A',
        'warning' => '#8A5A00',
        'info' => '#175CD3',
    ],
    'font_family' => "'Plus Jakarta Sans', 'Segoe UI', system-ui, -apple-system, sans-serif",
    'logo_original' => 'Khaleefah Reload Tech Logo.png',
    'logo_assets' => [
        'full' => '/assets/img/logo.png',
        'webp' => '/assets/img/logo.webp',
        'small' => '/assets/img/logo-sm.png',
        'favicon' => '/assets/img/favicon.png',
    ],
    'launch_plan' => [
        'provider_plan_id' => '265',
        'network_id' => 1,
        'network' => 'MTN',
        'name' => 'MTN 10GB (AWOOF)',
        'allowance' => '10GB',
        'validity' => '1 Day',
    ],
];
