<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Auto-expire / zombie-complete scheduler
    |--------------------------------------------------------------------------
    |
    | Settings consumed by `App\Console\Commands\ExpireStaleTrips` (the
    | `php artisan trips:expire-stale` command), which runs every 15 min
    | via the kernel schedule (see routes/console.php).
    |
    | - auto_expire_enabled
    |     Master kill-switch. If false, the command exits early and
    |     touches nothing — useful as an instant production rollback.
    |
    | - expire_grace_hours
    |     How many hours past `departure_at` a published/full trip is
    |     allowed to sit before being flipped to `expired`. 12h is the
    |     production default: a trip that never started 12h after its
    |     departure time is not going to (it is not the trip duration) without leaving stale rows
    |     polluting "active" surfaces too long.
    |
    | - zombie_complete_hours
    |     How many hours past `departure_at` an `in_progress` trip is
    |     allowed to sit before being auto-completed. 36h covers Turkey's
    |     longest provincial routes (Edirne → Hakkari, ~21h of driving)
    |     plus breaks, and matches the mobile-side
    |     `isTripExpiredForPendingRequest` zombie rule.
    |
    | - batch_size
    |     Maximum rows the command flips per status-class per run. Keeps
    |     the table from being held under a long write lock when a
    |     backlog accumulates. The scheduler runs every 15 min, so a
    |     batch_size of 200 drains 800 rows/hour worst-case.
    |
    */

    'auto_expire_enabled' => env('TRIPS_AUTO_EXPIRE_ENABLED', true),

    'expire_grace_hours' => (int) env('TRIPS_EXPIRE_GRACE_HOURS', 12),

    'zombie_complete_hours' => (int) env('TRIPS_ZOMBIE_COMPLETE_HOURS', 36),

    'batch_size' => (int) env('TRIPS_EXPIRE_BATCH_SIZE', 200),

];
