<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default OTP driver
    |--------------------------------------------------------------------------
    |
    | Which OtpSenderContract implementation the container should bind.
    |
    | Available drivers:
    |   - "null"          No-op. The SAFE default — used by tests and when
    |                     OTP delivery is intentionally disabled. Chosen as
    |                     the fallback so a missing OTP_DRIVER in production
    |                     never silently writes codes to the log (see "log").
    |   - "log"           Writes the OTP code to laravel.log under a clearly
    |                     marked "[DEV OTP]" prefix. Local development ONLY.
    |                     Refused at boot in production (AppServiceProvider).
    |   - "whatsapp_n8n"  POSTs to an n8n webhook that owns the WhatsApp
    |                     Business Cloud API call. The production driver.
    |
    | Production MUST set OTP_DRIVER=whatsapp_n8n explicitly. Leaving it unset
    | falls back to "null" (no codes delivered) rather than leaking codes to
    | the log; setting it to "log" in production refuses to boot.
    |
    */
    'driver' => env('OTP_DRIVER', 'null'),

    /*
    |--------------------------------------------------------------------------
    | Code lifetime in minutes
    |--------------------------------------------------------------------------
    */
    'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 10),

    /*
    |--------------------------------------------------------------------------
    | Max verification attempts per issued code
    |--------------------------------------------------------------------------
    |
    | After this many wrong guesses the code is invalidated. The user must
    | request a new OTP to try again.
    |
    */
    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),

    /*
    |--------------------------------------------------------------------------
    | Driver-specific settings
    |--------------------------------------------------------------------------
    |
    | The foundation wires the shape so future drivers slot in without
    | changing callers. The whatsapp_n8n webhook URL is blank by default;
    | the driver must fail fast if it's blank when the driver is selected.
    |
    */
    'drivers' => [

        'null' => [
            // no settings
        ],

        'log' => [
            // no settings
        ],

        'whatsapp_n8n' => [
            'webhook_url' => env('OTP_WHATSAPP_N8N_WEBHOOK_URL'),
        ],

    ],

];
