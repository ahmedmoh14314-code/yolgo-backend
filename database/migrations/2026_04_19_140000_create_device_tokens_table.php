<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * device_tokens — one row per FCM registration on a device.
 *
 * `token` is globally unique because FCM tokens are scoped to an
 * installation, not a user. When a different user signs in on the
 * same device, the upsert simply transfers ownership (user_id
 * changes; the row stays).
 *
 * `last_seen_at` is bumped on every register call so we can later
 * prune tokens that haven't checked in for months. Out of scope
 * for v1 — added now so the column exists when we need it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('token', 255);
            $table->enum('platform', ['ios', 'android']);
            $table->string('app_version', 50)->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique('token');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
    }
};
