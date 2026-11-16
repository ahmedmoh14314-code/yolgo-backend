<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-user UI language ("en" / "tr").
 *
 * Push notifications and emails are rendered for their RECIPIENT, who is
 * usually not the user whose request triggered them (a rider's request
 * notifies the driver). The recipient's language therefore has to be
 * stored. Nullable and additive: existing users keep the default locale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 5)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('locale');
        });
    }
};
