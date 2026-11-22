<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Runs the demo dataset in dependency order. Everything is idempotent —
 * re-running `php artisan db:seed` will not create duplicates.
 *
 * To seed only a subset, run one of them directly, e.g.:
 *   php artisan db:seed --class=DemoUsersSeeder
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            DemoUsersSeeder::class,
            DemoTripsSeeder::class,
            ShowcaseSeeder::class,
        ]);
    }
}
