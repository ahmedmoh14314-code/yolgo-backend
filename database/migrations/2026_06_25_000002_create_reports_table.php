<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates `reports` — the moderation PRODUCER table anticipated by the
 * `moderation_cases` migration. A report is an immutable record that something
 * (a user via the future app, or an automated system signal) reported a subject.
 *
 * Reports are producers ONLY: each one feeds exactly one moderation Case, which
 * remains the workflow entity (status, actions, resolution all live on the case,
 * never here). Reports carry no workflow and no audit trail of their own.
 *
 * Append-only: a report is created once and never updated or deleted — hence
 * `created_at` only, no `updated_at`. Subject uses the same generic alias + id
 * convention as moderation_cases, so a new target type stays a one-line code
 * change, never a schema change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table): void {
            $table->id();

            // Every report feeds exactly one case (the workflow entity). Cases
            // are never hard-deleted; cascade only preserves integrity if one is.
            $table->foreignId('moderation_case_id')
                ->constrained('moderation_cases')
                ->cascadeOnDelete();

            // How the report was produced. `user` = a person reported via the
            // (future) app; `system` = an automated signal. There is NO admin
            // source — admins open cases directly, they do not file reports.
            $table->string('source', 32);  // user | system

            // The producing user. NULL for system-generated reports. nullOnDelete
            // so the report survives if that user row is ever removed (users are
            // suspended, not deleted).
            $table->foreignId('reporter_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Generic subject — alias + id, identical convention to moderation_cases.
            $table->string('subject_type', 32);  // user | trip
            $table->unsignedBigInteger('subject_id');

            $table->string('category', 40);  // safety | scam_fraud | …
            $table->text('reason');          // the producer's free-text reason

            // Immutable producer record: created_at only, NO updated_at.
            $table->timestamp('created_at')->nullable();

            // For the future "reports against subject X" lookups.
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
