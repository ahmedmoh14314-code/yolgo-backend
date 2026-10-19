<?php

declare(strict_types=1);

use App\Exceptions\StateConflictException;
use App\Models\Trip;
use App\Support\StateMachines\TripLifecycle;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function tripLifecycle(): TripLifecycle
{
    return new TripLifecycle;
}

function tripInStatus(string $status): Trip
{
    // Factories bypass $fillable, so we can seed any from-state directly.
    return Trip::factory()->create(['status' => $status]);
}

it('allows every legal transition and persists the new status', function (string $from, string $to) {
    $trip = tripInStatus($from);

    $returned = tripLifecycle()->transition($trip, $to);

    expect($returned->status)->toBe($to);
    expect($trip->fresh()->status)->toBe($to);
})->with([
    'published → full' => [Trip::STATUS_PUBLISHED, Trip::STATUS_FULL],
    'published → in_progress' => [Trip::STATUS_PUBLISHED, Trip::STATUS_IN_PROGRESS],
    'published → cancelled' => [Trip::STATUS_PUBLISHED, Trip::STATUS_CANCELLED],
    'published → expired' => [Trip::STATUS_PUBLISHED, Trip::STATUS_EXPIRED],
    'full → published' => [Trip::STATUS_FULL, Trip::STATUS_PUBLISHED],
    'full → in_progress' => [Trip::STATUS_FULL, Trip::STATUS_IN_PROGRESS],
    'full → cancelled' => [Trip::STATUS_FULL, Trip::STATUS_CANCELLED],
    'full → expired' => [Trip::STATUS_FULL, Trip::STATUS_EXPIRED],
    'in_progress → completed' => [Trip::STATUS_IN_PROGRESS, Trip::STATUS_COMPLETED],
]);

it('rejects an illegal transition with StateConflictException and does not mutate', function (string $from, string $to) {
    $trip = tripInStatus($from);

    expect(fn () => tripLifecycle()->transition($trip, $to))
        ->toThrow(StateConflictException::class);

    expect($trip->fresh()->status)->toBe($from);
})->with([
    'published → completed (no direct edge)' => [Trip::STATUS_PUBLISHED, Trip::STATUS_COMPLETED],
    'in_progress → cancelled' => [Trip::STATUS_IN_PROGRESS, Trip::STATUS_CANCELLED],
    'in_progress → expired' => [Trip::STATUS_IN_PROGRESS, Trip::STATUS_EXPIRED],
    'completed → published (terminal)' => [Trip::STATUS_COMPLETED, Trip::STATUS_PUBLISHED],
    'cancelled → published (terminal)' => [Trip::STATUS_CANCELLED, Trip::STATUS_PUBLISHED],
    'expired → in_progress (terminal)' => [Trip::STATUS_EXPIRED, Trip::STATUS_IN_PROGRESS],
]);

it('passes a caller-supplied conflict message through to the exception', function () {
    $trip = tripInStatus(Trip::STATUS_COMPLETED);

    expect(fn () => tripLifecycle()->transition($trip, Trip::STATUS_IN_PROGRESS, 'لا يمكن بدء هذه الرحلة.'))
        ->toThrow(StateConflictException::class, 'لا يمكن بدء هذه الرحلة.');
});
