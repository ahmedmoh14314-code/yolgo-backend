<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds `was_accepted_at` to seat_requests so chat history survives the
 * trip lifecycle. Once a booking has ever been accepted, this column is
 * set and never cleared — chat read access keys off it instead of the
 * mutable `status` column. See ChatService + ContactService for the
 * read-gate / write-gate split that uses this field.
 *
 * Backfill is performed in two passes:
 *   1. Currently-accepted rows → set was_accepted_at = updated_at
 *      (best signal we have without a status-history table).
 *   2. Cancelled rows that already have messages → also set
 *      was_accepted_at = updated_at. The presence of messages proves
 *      the booking was once accepted (chat is gated to accepted-only
 *      writes pre-migration).
 *
 * Rows that are pending/rejected/cancelled-without-messages stay NULL,
 * which correctly excludes them from chat (they were never accepted).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seat_requests', function (Blueprint $t): void {
            $t->timestamp('was_accepted_at')->nullable()->after('status');
            $t->index(['user_id', 'was_accepted_at']);
        });

        // Pass 1: currently-accepted rows.
        DB::statement("
            UPDATE seat_requests
            SET was_accepted_at = updated_at
            WHERE status = 'accepted'
        ");

        // Pass 2: cancelled rows that already have messages — they were
        // accepted at some point, before being cancelled.
        // NOTE: no table alias on the UPDATE target — SQLite (used in
        // the test suite) rejects `UPDATE table alias`. Both MySQL and
        // SQLite accept the fully-qualified column form below.
        DB::statement("
            UPDATE seat_requests
            SET was_accepted_at = updated_at
            WHERE status = 'cancelled'
              AND was_accepted_at IS NULL
              AND EXISTS (
                  SELECT 1 FROM messages m WHERE m.seat_request_id = seat_requests.id
              )
        ");
    }

    public function down(): void
    {
        Schema::table('seat_requests', function (Blueprint $t): void {
            $t->dropIndex(['user_id', 'was_accepted_at']);
            $t->dropColumn('was_accepted_at');
        });
    }
};
