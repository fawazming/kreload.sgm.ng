<?php
return [
    'provider' => [
        'name' => 'GladTidings Infrastructure',
        'base_url' => 'https://www.gladtidingsdata.com',
        // Verified from the GladtidingsDataDoc Postman collection:
        'paths' => [
            'plans' => '/api/services/',
            'purchase' => '/api/data/',
            'status' => '/api/data/requery/',
            'history' => '/api/data/',
            'wallet' => '/api/v2/Wallet_summary/',
            'user' => '/api/user/',
        ],
        'auth_scheme' => 'token', // Authorization: Token <API_TOKEN>
        'networks' => [
            1 => ['name' => 'MTN', 'slug' => 'mtn'],
            2 => ['name' => 'Airtel', 'slug' => 'airtel'],
            3 => ['name' => 'Glo', 'slug' => 'glo'],
            4 => ['name' => '9mobile', 'slug' => '9mobile'],
        ],
    ],
    'rivo' => [
        'name' => 'Rivo',
        'base_url' => 'https://rivo.rayyantech.com.ng/',
        'paths' => [
            'create' => '/api/v1/payment/create',
            'status' => '/api/v1/payment/status/',
            'verify' => '/api/v1/payment/verify',
            'balance' => '/api/v1/balance',
        ],
    ],
    'telegram' => [
        'api_base' => 'https://api.telegram.org/bot',
    ],
];
