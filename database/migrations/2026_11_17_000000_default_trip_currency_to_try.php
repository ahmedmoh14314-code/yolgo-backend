<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Yolgo operates in Turkey: new trips default to Turkish lira.
 *
 * Only the column DEFAULT changes. Existing rows are deliberately left as
 * they are (no data rewrite): converting a stored amount between currencies
 * is not a schema concern. The application already writes `TRY` explicitly
 * (Trip::$attributes), so this default only covers raw inserts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->string('currency', 3)->default('TRY')->change();
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->string('currency', 3)->default('SYP')->change();
        });
    }
};
