<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $table->string('origin_city', 100);
            $table->string('origin_area', 100);
            $table->string('destination_city', 100);
            $table->string('destination_area', 100);
            $table->dateTime('departure_at');
            $table->unsignedTinyInteger('available_seats');
            $table->unsignedInteger('price');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('published');
            $table->timestamps();

            $table->index('driver_id');
            $table->index(['origin_city', 'destination_city', 'departure_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trips');
    }
};
