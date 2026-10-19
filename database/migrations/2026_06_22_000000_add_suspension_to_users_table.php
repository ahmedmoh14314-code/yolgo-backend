<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds account-suspension state to `users` (Phase 3 enforcement, first slice).
 *
 * All columns are nullable with no default, so every existing row is "not
 * suspended" — `User::isSuspended()` returns false and no mobile behavior
 * changes. Suspension semantics:
 *   - suspended_at        : when the current suspension was applied. NULL = the
 *                           user has never been suspended (the presence flag).
 *                           Cleared on unsuspend.
 *   - suspended_until     : NULL while suspended = PERMANENT; a FUTURE value =
 *                           temporary (auto-lifts once it passes, via the lazy
 *                           User::isSuspended() check — no cron in this slice).
 *   - suspended_by_admin_id : the AdminUser who suspended (FK admin_users).
 *   - suspension_reason   : short operator reason (admin-visible; NEVER mobile).
 *   - suspension_note     : internal-only detail (NEVER any mobile response).
 *
 * The history of every suspend/unsuspend lives in `admin_audit_logs`; these
 * columns hold the CURRENT state only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable()->index();
            $table->timestamp('suspended_until')->nullable();
            $table->unsignedBigInteger('suspended_by_admin_id')->nullable();
            $table->string('suspension_reason', 255)->nullable();
            $table->text('suspension_note')->nullable();
        });

        // SQLite (the test driver) cannot ADD a foreign key to an existing
        // table, so the real FK constraint is created only on engines that
        // support it (MySQL in prod). App-level integrity is unaffected.
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('users', function (Blueprint $table): void {
                $table->foreign('suspended_by_admin_id')
                    ->references('id')->on('admin_users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() !== 'sqlite') {
                $table->dropForeign(['suspended_by_admin_id']);
            }
            $table->dropColumn([
                'suspended_at',
                'suspended_until',
                'suspended_by_admin_id',
                'suspension_reason',
                'suspension_note',
            ]);
        });
    }
};
