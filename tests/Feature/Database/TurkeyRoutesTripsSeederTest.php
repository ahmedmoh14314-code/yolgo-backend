<?php

declare(strict_types=1);

use App\Models\Trip;
use App\Models\User;
use App\Support\Geo\TurkeyProvinces;
use Database\Seeders\TurkeyRoutesTripsSeeder;

it('seeds one driver with a vehicle per province', function () {
    $this->seed(TurkeyRoutesTripsSeeder::class);

    $drivers = User::where('email', 'like', 'seed-routes-%@routes.test')->get();
    expect($drivers)->toHaveCount(12);
    foreach ($drivers as $driver) {
        expect($driver->account_type)->toBe('driver')
            ->and($driver->vehicle)->not->toBeNull()
            ->and($driver->phone)->toMatch('/^\+905\d{9}$/');
    }
});

it('seeds every ordered province pair exactly once with valid ids and TRY prices', function () {
    $this->seed(TurkeyRoutesTripsSeeder::class);

    $trips = Trip::all();
    expect($trips)->toHaveCount(132)
        ->and($trips->map(fn (Trip $t) => $t->origin_city.'→'.$t->destination_city)->unique())->toHaveCount(132);

    foreach ($trips as $trip) {
        expect($trip->origin_city)->not->toBe($trip->destination_city)
            ->and(TurkeyProvinces::exists($trip->origin_city))->toBeTrue()
            ->and(TurkeyProvinces::exists($trip->destination_city))->toBeTrue()
            ->and($trip->currency)->toBe('TRY')
            ->and($trip->price)->toBeLessThanOrEqual(Trip::PRICE_MAX);
    }
});

it('is idempotent', function () {
    $this->seed(TurkeyRoutesTripsSeeder::class);
    $this->seed(TurkeyRoutesTripsSeeder::class);

    expect(Trip::count())->toBe(132)
        ->and(User::where('email', 'like', 'seed-routes-%@routes.test')->count())->toBe(12);
});
