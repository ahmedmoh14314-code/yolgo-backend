<?php

declare(strict_types=1);

use App\Models\SeatRequest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The original `unique(user_id, trip_id)` was status-blind: it allowed only
 * ONE seat request per (rider, trip) for all time, so once a rider had any
 * row (even cancelled or rejected) they could never request that trip again
 * — the re-request INSERT was rejected by the DB.
 *
 * Replace it with a STATUS-AWARE uniqueness token, `active_slot`:
 *   - holds "{user_id}-{trip_id}" while the request is ACTIVE (pending /
 *     accepted) — the service maintains it on every transition;
 *   - is NULL when the request is terminal (rejected / cancelled).
 *
 * A unique index on `active_slot` then enforces "at most one ACTIVE request
 * per (rider, trip)" at the DB level (race-safe backstop), while permitting
 * any number of terminal rows — both MySQL and SQLite allow multiple NULLs
 * in a unique index. This is portable across the SQLite test DB and the
 * MySQL production DB (neither a MySQL partial index nor a generated column
 * would work cleanly on both).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Add the nullable slot column.
        Schema::table('seat_requests', function (Blueprint $table): void {
            $table->string('active_slot')->nullable()->after('status');
        });

        // 2) Backfill: only ACTIVE rows occupy a slot; terminal rows stay
        //    NULL. Done in PHP to stay dialect-agnostic (SQLite/MySQL). The
        //    old unique guaranteed at most one row per (user, trip), so the
        //    backfilled tokens cannot collide.
        foreach (
            DB::table('seat_requests')
                ->whereIn('status', [SeatRequest::STATUS_PENDING, SeatRequest::STATUS_ACCEPTED])
                ->select('id', 'user_id', 'trip_id')
                ->cursor() as $row
        ) {
            DB::table('seat_requests')
                ->where('id', $row->id)
                ->update(['active_slot' => $row->user_id.'-'.$row->trip_id]);
        }

        // 3) Swap the status-blind unique for the status-aware one. (FK
        //    indexes on user_id / trip_id remain via foreignId() + the
        //    composite status indexes, so dropping this unique is safe.)
        Schema::table('seat_requests', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'trip_id']);
        });

        Schema::table('seat_requests', function (Blueprint $table): void {
            $table->unique('active_slot');
        });
    }

    public function down(): void
    {
        Schema::table('seat_requests', function (Blueprint $table): void {
            $table->dropUnique(['active_slot']);
        });

        Schema::table('seat_requests', function (Blueprint $table): void {
            $table->dropColumn('active_slot');
        });

        // NOTE: re-adding the status-blind unique can fail if the rider has
        // re-requested a trip after cancelling (now legitimately >1 row per
        // pair). That is the inverse of the bug this migration fixes and is
        // only relevant on a manual rollback.
        Schema::table('seat_requests', function (Blueprint $table): void {
            $table->unique(['user_id', 'trip_id']);
        });
    }
};
