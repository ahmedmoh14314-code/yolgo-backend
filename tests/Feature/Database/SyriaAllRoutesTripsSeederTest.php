<?php

declare(strict_types=1);

use App\Models\Trip;
use App\Models\User;
use Database\Seeders\SyriaAllRoutesTripsSeeder;

const SEED_GOVERNORATES = [
    'دمشق', 'ريف دمشق', 'حلب', 'حمص', 'حماة', 'اللاذقية', 'طرطوس',
    'إدلب', 'درعا', 'السويداء', 'القنيطرة', 'دير الزور', 'الرقة', 'الحسكة',
];

it('seeds exactly 14 governorate drivers each with a vehicle', function () {
    $this->seed(SyriaAllRoutesTripsSeeder::class);

    $drivers = User::where('email', 'like', 'seed-routes-%@routes.test')->get();
    expect($drivers)->toHaveCount(14);
    foreach ($drivers as $driver) {
        expect($driver->account_type)->toBe('driver');
        expect($driver->vehicle)->not->toBeNull();
    }
});

it('seeds every ordered governorate pair exactly once (14 × 13 = 182)', function () {
    $this->seed(SyriaAllRoutesTripsSeeder::class);

    expect(Trip::count())->toBe(182);

    $pairs = Trip::all(['origin_city', 'destination_city'])
        ->map(fn (Trip $t) => $t->origin_city.'→'.$t->destination_city);

    // No self-pairs, all cities in the canonical set, every pair unique.
    expect($pairs->unique())->toHaveCount(182);
    foreach (Trip::all(['origin_city', 'destination_city']) as $t) {
        expect($t->origin_city)->not->toBe($t->destination_city);
        expect(SEED_GOVERNORATES)->toContain($t->origin_city);
        expect(SEED_GOVERNORATES)->toContain($t->destination_city);
    }

    // Every governorate is the origin of exactly 13 trips (to all others).
    foreach (SEED_GOVERNORATES as $gov) {
        expect(Trip::where('origin_city', $gov)->count())->toBe(13);
        expect(Trip::where('destination_city', $gov)->count())->toBe(13);
    }
});

it('seeds only published, upcoming, bookable trips (visible in the rider feed)', function () {
    $this->seed(SyriaAllRoutesTripsSeeder::class);

    expect(Trip::where('status', Trip::STATUS_PUBLISHED)->count())->toBe(182);
    expect(Trip::where('departure_at', '<=', now())->count())->toBe(0);
    expect(Trip::where('available_seats', '<', 1)->count())->toBe(0);
});

it('is idempotent — re-running keeps exactly 182 trips and 14 drivers', function () {
    $this->seed(SyriaAllRoutesTripsSeeder::class);
    $this->seed(SyriaAllRoutesTripsSeeder::class);
    $this->seed(SyriaAllRoutesTripsSeeder::class);

    expect(Trip::count())->toBe(182);
    expect(User::where('email', 'like', 'seed-routes-%@routes.test')->count())->toBe(14);
});
