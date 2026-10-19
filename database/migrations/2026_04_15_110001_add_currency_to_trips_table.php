<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds a `currency` column to `trips`. Allowed values are enforced
 * server-side via StoreTripRequest / UpdateTripRequest against a
 * short allowlist (SYP, USD). Existing rows back-fill to 'SYP'
 * since that was the implicit currency before this change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table): void {
            $table->string('currency', 3)->default('SYP')->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table): void {
            $table->dropColumn('currency');
        });
    }
};
