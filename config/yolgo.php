<?php

declare(strict_types=1);

// Yolgo product configuration. The URL/email defaults are LOCAL DEVELOPMENT
// PLACEHOLDERS only — TODO(owner): set the real public website URL and
// support inbox in the server .env during the deployment phase.
//
// Country settings are kept separate from language (config/app.php locales):
// a Turkish-speaking or English-speaking user is in the same market.
return [
    'website_url' => env('YOLGO_WEBSITE_URL', 'http://localhost:8000'),
    'support_email' => env('YOLGO_SUPPORT_EMAIL', 'support@yolgo.example'),

    'country' => [
        'code' => 'TR',
        'dial_code' => '+90',
        'currency' => 'TRY',
        'timezone' => 'Europe/Istanbul',
    ],
];
