<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates `moderation_cases` — the moderator work queue (Phase 3 reports
 * workflow, Slice 1).
 *
 * A Case is the unit of operational work the ops team OPENS, reviews and
 * resolves. It is deliberately NOT a "report": external reports/signals
 * (in-app reporting, automated fraud detection) land in a separate producer
 * table LATER and attach to a case — purely additive; this table never changes
 * for them.
 *
 * The subject association is generic (`subject_type` alias + `subject_id`) so
 * future targets (chat message, vehicle, rating, payment, verification, …) need
 * NO schema change — only a one-line code allowlist entry on the model. We store
 * a stable string alias (`user`, `trip`, …), NEVER an Eloquent class name, and
 * never register a global morph map (which would rewrite existing notifications
 * morphs on this DB).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_cases', function (Blueprint $table): void {
            $table->id();

            // Generic subject — alias + id. A new target type needs no migration.
            $table->string('subject_type', 32);
            $table->unsignedBigInteger('subject_id');

            $table->string('category', 40);   // safety | scam_fraud | …
            $table->text('summary');          // the moderator's description / context
            $table->string('source', 32)->default('proactive');  // how it came in
            $table->string('status', 20)->default('open');        // open|investigating|resolved|dismissed

            // The moderator who opened the case. nullable + nullOnDelete so the
            // case survives if that admin row is ever removed (admins are
            // normally disabled, not deleted). A FK in CREATE works on every
            // driver, including the sqlite test DB.
            $table->foreignId('opened_by_admin_id')
                ->nullable()
                ->constrained('admin_users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index('status');
            $table->index('category');
            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_cases');
    }
};
