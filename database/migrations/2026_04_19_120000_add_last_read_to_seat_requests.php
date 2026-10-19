<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds per-side "last read at" timestamps for the chat thread.
 *
 * A chat thread = one accepted seat request. Both the rider and the
 * driver participate. Each side has its own read marker so unread
 * counts don't collide.
 *
 * NULL means "the participant has never opened this thread" — every
 * existing message counts as unread for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seat_requests', function (Blueprint $table): void {
            $table->timestamp('rider_last_read_at')->nullable()->after('seats_count');
            $table->timestamp('driver_last_read_at')->nullable()->after('rider_last_read_at');
        });
    }

    public function down(): void
    {
        Schema::table('seat_requests', function (Blueprint $table): void {
            $table->dropColumn(['rider_last_read_at', 'driver_last_read_at']);
        });
    }
};
