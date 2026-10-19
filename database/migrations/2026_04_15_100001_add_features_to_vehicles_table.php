<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds a nullable JSON `features` column to the `vehicles` table.
 *
 * Stored as an array of short string codes from a server-side
 * allowlist (see UpsertVehicleRequest). Empty/absent features are
 * represented as either SQL NULL (no features chosen yet) or `[]`
 * (explicitly cleared).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->json('features')->nullable()->after('year');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropColumn('features');
        });
    }
};
