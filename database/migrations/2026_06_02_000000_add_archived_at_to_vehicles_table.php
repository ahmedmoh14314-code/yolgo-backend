<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Soft-archive marker for a driver's vehicle.
     *
     * Set when the owner switches to rider mode; cleared when they switch
     * back to driver (see AccountTypeSwitchService). The row is NEVER
     * deleted — published trips keep showing the vehicle, and a returning
     * driver reuses the same vehicle + photos instead of re-onboarding.
     *
     * Additive + nullable: existing rows default to NULL (= not archived),
     * so no backfill is required.
     */
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropColumn('archived_at');
        });
    }
};
