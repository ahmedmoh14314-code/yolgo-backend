<?php

declare(strict_types=1);

use App\Models\DriverRating;
use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\ShowcaseActivitySeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->seed(DemoUsersSeeder::class);
    $this->seed(ShowcaseActivitySeeder::class);
});

it('adds riders without photos and no women-only trips', function () {
    $riders = User::where('email', 'like', '%@'.ShowcaseActivitySeeder::RIDER_DOMAIN)->get();

    expect($riders)->toHaveCount(24)
        ->and($riders->whereNotNull('profile_photo_path'))->toHaveCount(0)
        ->and($riders->where('account_type', '!=', 'rider'))->toHaveCount(0)
        ->and(Trip::where('is_women_only', true)->count())->toBe(0);

    $women = User::whereIn('email', ['ayse.driver@demo.test', 'elif.rider@demo.test', 'zeynep.rider@demo.test'])->pluck('id');
    expect($women)->toHaveCount(3)
        ->and(Trip::whereIn('driver_id', $women)->count())->toBe(0)
        ->and(SeatRequest::whereIn('user_id', $women)->count())->toBe(0);
});

it('only rates accepted bookings on completed trips, by their own rider', function () {
    $ratings = DriverRating::with('seatRequest.trip')->get();
    expect($ratings->count())->toBeGreaterThan(80);

    foreach ($ratings as $rating) {
        expect($rating->seatRequest->status)->toBe(SeatRequest::STATUS_ACCEPTED)
            ->and($rating->seatRequest->trip->status)->toBe(Trip::STATUS_COMPLETED)
            ->and($rating->seatRequest->trip->departure_at->isPast())->toBeTrue()
            ->and($rating->seatRequest->user_id)->toBe($rating->rater_user_id)
            ->and($rating->seatRequest->trip->driver_id)->toBe($rating->driver_user_id)
            ->and($rating->created_at->isPast())->toBeTrue();
    }
});

it('keeps seat counts valid and chats only on accepted bookings', function () {
    foreach (Trip::with('driver.vehicle')->withSum(['seatRequests as taken' => fn ($q) => $q->where('status', 'accepted')], 'seats_count')->get() as $trip) {
        expect($trip->available_seats + (int) $trip->taken)->toBeLessThanOrEqual($trip->driver->vehicle->seat_count);
        if ($trip->status === Trip::STATUS_PUBLISHED) {
            expect($trip->available_seats)->toBeGreaterThan(0)
                ->and($trip->departure_at->isFuture())->toBeTrue();
        }
    }

    expect(Message::count())->toBeGreaterThan(100)
        ->and(Message::whereHas('seatRequest', fn ($q) => $q->where('status', '!=', 'accepted'))->count())->toBe(0)
        ->and(SeatRequest::where('status', 'pending')->count())->toBeGreaterThan(40);
});

it('can be re-run later and keeps bookings made by other accounts', function () {
    $counts = fn () => [Trip::count(), SeatRequest::count(), Message::count(), DriverRating::count(), User::count()];
    $before = $counts();
    $this->seed(ShowcaseActivitySeeder::class);
    expect($counts())->toBe($before);

    // A real account books a seat on a trip that also has a seeded passenger.
    $trip = Trip::where('status', 'published')
        ->whereHas('driver', fn ($q) => $q->where('email', 'like', '%@yolgo.demo'))
        ->whereHas('seatRequests', fn ($q) => $q->where('status', 'accepted'))->firstOrFail();
    $real = SeatRequest::factory()->create(['trip_id' => $trip->id]);

    $this->travel(20)->days();
    $this->seed(ShowcaseActivitySeeder::class);

    expect(SeatRequest::whereKey($real->id)->exists())->toBeTrue()
        ->and(Trip::where('status', 'published')->where('departure_at', '>', now())->count())->toBeGreaterThan(300);
});

it('uses Turkish wall-clock departure times', function () {
    foreach (Trip::where('status', 'published')->get() as $trip) {
        expect($trip->departure_at->copy()->setTimezone('Europe/Istanbul')->hour)->toBeBetween(7, 20);
    }
});
