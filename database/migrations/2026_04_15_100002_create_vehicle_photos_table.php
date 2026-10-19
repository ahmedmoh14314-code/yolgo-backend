<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates `vehicle_photos` to support multiple photos per vehicle
 * (exterior / interior / other).
 *
 * Data migration: any existing `vehicles.photo_path` value is copied
 * into `vehicle_photos` as `kind = 'exterior'` so legacy uploads
 * keep displaying. The `photo_path` column is intentionally KEPT on
 * `vehicles` for backward-compat — it no longer receives new writes,
 * but nothing in the code cares if it's stale. A future migration can
 * drop it once all clients are reading from `photos[]` only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_photos', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // 'exterior' | 'interior' | 'other'
            $table->string('path', 500);
            $table->timestamps();

            $table->index(['vehicle_id', 'kind']);
        });

        // One-time data migration: carry existing single photo forward.
        DB::table('vehicles')
            ->whereNotNull('photo_path')
            ->where('photo_path', '!=', '')
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                $now = now();
                $inserts = [];
                foreach ($rows as $vehicle) {
                    $inserts[] = [
                        'vehicle_id' => $vehicle->id,
                        'kind' => 'exterior',
                        'path' => $vehicle->photo_path,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                if (! empty($inserts)) {
                    DB::table('vehicle_photos')->insert($inserts);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_photos');
    }
};
