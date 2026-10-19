<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Idempotency replay window (hours)
    |--------------------------------------------------------------------------
    |
    | How long a successful response is cached and may be replayed for the
    | same (scope, Idempotency-Key) pair. After this window, the key is
    | treated as unused and a new request may execute.
    |
    */
    'ttl_hours' => (int) env('IDEMPOTENCY_TTL_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Cache store
    |--------------------------------------------------------------------------
    |
    | Which cache store to use for idempotency records. Defaults to the
    | framework default. The selected store must support atomic locks; the
    | database cache store and Redis both satisfy that requirement.
    |
    */
    'store' => env('IDEMPOTENCY_CACHE_STORE'),

];
