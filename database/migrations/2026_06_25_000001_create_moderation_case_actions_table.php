<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates `moderation_case_actions` — the ledger of moderation actions performed
 * from within a case (Phase 3 reports workflow, Slice 2: the case becomes a
 * workspace).
 *
 * Every row references its `moderation_case_id`. The action itself (e.g.
 * suspending the case subject) is executed by REUSING the existing business
 * service (SuspendUserService) — this table only records the case linkage + a
 * non-PII snapshot. Append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_case_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('moderation_case_id')
                ->constrained('moderation_cases')
                ->cascadeOnDelete();
            $table->string('action', 40);       // e.g. user.suspended
            $table->string('target_type', 32);  // user | trip
            $table->unsignedBigInteger('target_id');
            $table->foreignId('performed_by_admin_id')
                ->nullable()
                ->constrained('admin_users')
                ->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_case_actions');
    }
};
