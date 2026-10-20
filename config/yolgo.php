<?php

declare(strict_types=1);

// Yolgo product configuration. The defaults are LOCAL DEVELOPMENT
// PLACEHOLDERS only — TODO(owner): set the real public website URL and
// support inbox in the server .env during the deployment phase.
return [
    'website_url' => env('YOLGO_WEBSITE_URL', 'http://localhost:8000'),
    'support_email' => env('YOLGO_SUPPORT_EMAIL', 'support@yolgo.example'),
];
