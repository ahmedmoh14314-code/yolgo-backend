<?php

declare(strict_types=1);

return [
    'paths' => ['v1/admin/*'],

    'allowed_methods' => ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS'],

    // Browser origins allowed to call the admin API. Environment-driven so no
    // deployment domain lives in source: ADMIN_PANEL_ORIGINS is a
    // comma-separated list; the default keeps local Vite development working.
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ADMIN_PANEL_ORIGINS', 'http://localhost:5173,http://127.0.0.1:5173')),
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Accept',
        'Authorization',
        'Content-Type',
        'Idempotency-Key',
    ],

    'exposed_headers' => [],

    'max_age' => 3600,

    'supports_credentials' => false,
];
