<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates `moderation_case_notes` — free-text INTERNAL notes a moderator attaches
 * to a case (investigation context that isn't an action). Append-only: a note is
 * created once and never edited or deleted → `created_at` only, no `updated_at`.
 * A FK in CREATE works on every driver including the sqlite test DB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_case_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('moderation_case_id')
                ->constrained('moderation_cases')
                ->cascadeOnDelete();
            // The author. nullable + nullOnDelete so the note survives if that
            // admin row is ever removed (admins are disabled, not deleted).
            $table->foreignId('admin_id')
                ->nullable()
                ->constrained('admin_users')
                ->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_case_notes');
    }
};
