<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail for trust-relevant events (the table the interim
 * `Log::info('trust.transition.*')` lines graduate into — see
 * trust-flows notes and laravel-api.md §19).
 *
 * Additive and reversible. Rows are immutable: only `created_at`, no
 * `updated_at`. `from_state` / `to_state` are intentionally NOT added here —
 * the current trust-event sites do not carry them; they belong to a later
 * atomic-in-transition refinement that actually supplies the from→to context.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();

            // Actor. Nullable so system-originated events (and rows that
            // outlive a deleted user) are still recorded.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // The trust-event key `trust.transition.<entity_type>.<action>`
            // decomposes into these two columns (greppable + replayable).
            $table->string('entity_type');
            $table->unsignedBigInteger('entity_id');
            $table->string('action');

            // Everything else the interim log carried (counts, post-state,
            // cancelled_by, etc.) — no PII (see trust-flows notes).
            $table->json('metadata')->nullable();

            $table->timestamp('created_at')->nullable();

            $table->index(['entity_type', 'entity_id']);
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
