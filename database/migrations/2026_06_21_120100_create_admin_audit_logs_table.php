<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit trail for ADMIN actions. Deliberately separate from the
 * trust `audit_logs` table: that one's `user_id` is an FK to `users`, but an
 * admin actor lives in `admin_users`, and admin rows also carry an `ip_address`
 * the trust trail does not. Every state-changing admin action writes one row
 * here via App\Services\Admin\AdminAuditLogger. Rows are immutable (created_at
 * only, no updated_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();

            // The admin who performed the action. cascadeOnDelete is harmless
            // in practice (admins are deactivated, not deleted) but keeps the
            // FK clean if one ever is.
            $table->foreignId('admin_id')->constrained('admin_users')->cascadeOnDelete();

            // Dotted action namespace, e.g. `user.suspended`, `trip.cancelled`,
            // `report.actioned`, `admin.created` (greppable, like AuditLogger).
            $table->string('action');

            // Polymorphic target: 'user' | 'trip' | 'report' | 'admin' ...
            $table->string('target_type');
            $table->unsignedBigInteger('target_id');

            // Reason + before/after snippets. NO raw PII (see BeforeSend policy).
            $table->json('metadata')->nullable();

            $table->string('ip_address', 45)->nullable();

            $table->timestamp('created_at')->nullable();

            $table->index(['target_type', 'target_id']);
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
    }
};
