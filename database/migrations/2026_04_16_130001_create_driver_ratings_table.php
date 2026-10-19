<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rater_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('driver_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('seat_request_id')->constrained('seat_requests')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating'); // 1..5, app-level constraint
            $table->text('comment')->nullable();
            $table->timestamps();

            // One rating per (rater, seat_request) — supports edits via UPDATE.
            $table->unique(['rater_user_id', 'seat_request_id']);
            $table->index('driver_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_ratings');
    }
};
