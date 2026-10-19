<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Trip lifecycle cleanup
|--------------------------------------------------------------------------
|
| Runs every 15 minutes to:
|   (A) flip stale published/full trips → expired (12h grace, configurable)
|   (B) auto-complete zombie in_progress trips (24h, configurable)
|
| Safety:
|   - withoutOverlapping(): a long-running invocation can't be re-entered
|     by the next tick (default lock TTL is 1440 minutes — fine here).
|   - onOneServer(): when scaled horizontally, only one app server fires
|     this per tick. No-op on single-server deployments.
|   - runInBackground(): the schedule loop isn't blocked on the command's
|     I/O (DB updates).
|   - The command itself respects config('trips.auto_expire_enabled') as
|     a kill-switch, so production rollback is one env flip away.
|
| Requires `php artisan schedule:run` to be invoked every minute via
| host cron (server provisioning concern, out of scope here).
*/
Schedule::command('trips:expire-stale')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

Schedule::command('sanctum:prune-expired --hours=24')
    ->daily()
    ->onOneServer();
