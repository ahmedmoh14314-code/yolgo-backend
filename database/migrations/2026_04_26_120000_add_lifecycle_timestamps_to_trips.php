<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds two audit timestamps to support the auto-expire / zombie-complete
 * scheduler.
 *
 *   - expired_at        : set when trips:expire-stale flips a stale
 *                          published/full trip to status='expired'.
 *                          NULL on every other status.
 *
 *   - auto_completed_at : set when trips:expire-stale flips a stale
 *                          in_progress trip to status='completed' under
 *                          the 24h zombie rule. Lets analytics + support
 *                          distinguish system-completed from
 *                          driver-completed without overloading status.
 *                          NULL on driver-completed (and all other
 *                          statuses).
 *
 * The `status` column is already varchar(20) (see
 * 2026_04_10_020000_create_trips_table.php), so the new value
 * `'expired'` requires no schema change. Both new columns are nullable
 * → migration is fully backward-compatible; no data backfill needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t): void {
            $t->timestamp('expired_at')->nullable()->after('status');
            $t->timestamp('auto_completed_at')->nullable()->after('expired_at');
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $t): void {
            $t->dropColumn(['expired_at', 'auto_completed_at']);
        });
    }
};
