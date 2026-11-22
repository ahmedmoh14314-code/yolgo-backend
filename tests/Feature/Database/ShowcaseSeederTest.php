<?php

declare(strict_types=1);

use App\Models\Trip;
use App\Models\User;
use App\Models\VehiclePhoto;
use App\Support\Geo\TurkeyProvinces;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ShowcaseSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

function showcaseDrivers()
{
    return User::where('email', 'like', '%@'.ShowcaseSeeder::EMAIL_DOMAIN)->get();
}

it('seeds 24 verified drivers with a portrait and a photographed vehicle that exist on disk', function () {
    $this->seed(ShowcaseSeeder::class);

    $drivers = showcaseDrivers();
    expect($drivers)->toHaveCount(24);

    foreach ($drivers as $driver) {
        expect($driver->account_type)->toBe('driver')
            ->and($driver->email_verified_at)->not->toBeNull()
            ->and($driver->phone)->toMatch('/^\+905\d{9}$/')
            ->and($driver->first_name)->not->toBe('Driver')
            ->and(Storage::disk('public')->exists($driver->profile_photo_path))->toBeTrue();

        $photos = VehiclePhoto::where('vehicle_id', $driver->vehicle->id)->get();
        expect($photos)->toHaveCount(1)
            ->and(Storage::disk('public')->exists($photos->first()->path))->toBeTrue();
    }

    expect($drivers->pluck('email')->unique())->toHaveCount(24);
});

it('seeds upcoming, published trips with valid provinces, seats and distance-based prices', function () {
    $this->seed(ShowcaseSeeder::class);

    $trips = Trip::all();
    expect($trips->count())->toBeGreaterThanOrEqual(300);

    foreach ($trips as $trip) {
        expect($trip->status)->toBe(Trip::STATUS_PUBLISHED)
            ->and($trip->departure_at->isFuture())->toBeTrue()
            ->and($trip->departure_at->lessThan(now()->addDays(17)))->toBeTrue()
            ->and(TurkeyProvinces::exists($trip->origin_city))->toBeTrue()
            ->and(TurkeyProvinces::exists($trip->destination_city))->toBeTrue()
            ->and($trip->origin_city)->not->toBe($trip->destination_city)
            ->and($trip->available_seats)->toBeBetween(1, $trip->driver->vehicle->seat_count)
            ->and($trip->price)->toBeBetween(150, Trip::PRICE_MAX)
            ->and($trip->currency)->toBe('TRY')
            ->and($trip->is_women_only)->toBeFalse();
    }

    // Longer routes cost more.
    expect(ShowcaseSeeder::price('istanbul', 'ankara'))->toBeGreaterThan(ShowcaseSeeder::price('istanbul', 'kocaeli'))
        ->and(ShowcaseSeeder::price('istanbul', 'ankara'))->toBe(ShowcaseSeeder::price('ankara', 'istanbul'));
});

it('is idempotent', function () {
    $this->seed(ShowcaseSeeder::class);
    $first = Trip::count();

    $this->seed(ShowcaseSeeder::class);

    expect(Trip::count())->toBe($first)
        ->and(showcaseDrivers())->toHaveCount(24);
});

it('gives the full demo dataset photos for men only', function () {
    $this->seed(DatabaseSeeder::class);

    foreach (['ayse.driver@demo.test', 'elif.rider@demo.test', 'zeynep.rider@demo.test'] as $email) {
        expect(User::where('email', $email)->value('profile_photo_path'))->toBeNull();
    }

    $withPhoto = User::whereNotNull('profile_photo_path')->get();
    expect($withPhoto)->toHaveCount(30);
    foreach ($withPhoto as $user) {
        expect($user->profile_photo_path)->toStartWith('seed/avatars/man-')
            ->and(Storage::disk('public')->exists($user->profile_photo_path))->toBeTrue();
    }

    // Demo names line up with their login emails.
    expect(User::where('email', 'mehmet.driver@demo.test')->value('first_name'))->toBe('Mehmet')
        ->and(User::where('email', 'ahmet.driver@demo.test')->value('first_name'))->toBe('Ahmet');
});
