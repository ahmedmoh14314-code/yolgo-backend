<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds `assigned_admin_id` to moderation_cases — the admin currently handling the
 * case. Additive + nullable (existing cases stay unassigned = NULL). No FK
 * constraint: adding one via ALTER fails on the sqlite test driver, and admins
 * are disabled (never deleted), so a dangling id can't occur in practice; the
 * Eloquent relation resolves by id regardless.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moderation_cases', function (Blueprint $table): void {
            $table->unsignedBigInteger('assigned_admin_id')->nullable()->after('opened_by_admin_id');
            $table->index('assigned_admin_id');
        });
    }

    public function down(): void
    {
        Schema::table('moderation_cases', function (Blueprint $table): void {
            $table->dropIndex(['assigned_admin_id']);
            $table->dropColumn('assigned_admin_id');
        });
    }
};
