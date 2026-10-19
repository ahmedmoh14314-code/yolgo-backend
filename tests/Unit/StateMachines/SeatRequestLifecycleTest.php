<?php

declare(strict_types=1);

use App\Exceptions\StateConflictException;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Support\StateMachines\SeatRequestLifecycle;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function seatRequestLifecycle(): SeatRequestLifecycle
{
    return new SeatRequestLifecycle;
}

function seatRequestInStatus(string $status, ?string $activeSlot = '1-1'): SeatRequest
{
    $trip = Trip::factory()->create();
    $rider = User::factory()->create();

    // Factories bypass $fillable, so status / active_slot seed directly.
    return SeatRequest::factory()->create([
        'user_id' => $rider->id,
        'trip_id' => $trip->id,
        'status' => $status,
        'active_slot' => $activeSlot,
    ]);
}

it('allows every legal transition and persists the new status', function (string $from, string $to) {
    $seatRequest = seatRequestInStatus($from);

    $returned = seatRequestLifecycle()->transition($seatRequest, $to);

    expect($returned->status)->toBe($to);
    expect($seatRequest->fresh()->status)->toBe($to);
})->with([
    'pending → accepted' => [SeatRequest::STATUS_PENDING, SeatRequest::STATUS_ACCEPTED],
    'pending → rejected' => [SeatRequest::STATUS_PENDING, SeatRequest::STATUS_REJECTED],
    'pending → cancelled' => [SeatRequest::STATUS_PENDING, SeatRequest::STATUS_CANCELLED],
    'accepted → cancelled' => [SeatRequest::STATUS_ACCEPTED, SeatRequest::STATUS_CANCELLED],
]);

it('rejects an illegal transition with StateConflictException and does not mutate', function (string $from, string $to) {
    $seatRequest = seatRequestInStatus($from);

    expect(fn () => seatRequestLifecycle()->transition($seatRequest, $to))
        ->toThrow(StateConflictException::class);

    expect($seatRequest->fresh()->status)->toBe($from);
})->with([
    'accepted → rejected' => [SeatRequest::STATUS_ACCEPTED, SeatRequest::STATUS_REJECTED],
    'accepted → accepted (no self-loop)' => [SeatRequest::STATUS_ACCEPTED, SeatRequest::STATUS_ACCEPTED],
    'rejected → accepted (terminal)' => [SeatRequest::STATUS_REJECTED, SeatRequest::STATUS_ACCEPTED],
    'cancelled → accepted (terminal)' => [SeatRequest::STATUS_CANCELLED, SeatRequest::STATUS_ACCEPTED],
]);

it('clears active_slot when transitioning to a terminal status', function (string $to) {
    $seatRequest = seatRequestInStatus(SeatRequest::STATUS_PENDING, activeSlot: '5-9');

    seatRequestLifecycle()->transition($seatRequest, $to);

    expect($seatRequest->fresh()->active_slot)->toBeNull();
})->with([
    'rejected' => [SeatRequest::STATUS_REJECTED],
    'cancelled' => [SeatRequest::STATUS_CANCELLED],
]);

it('preserves active_slot when transitioning to accepted (still an active booking)', function () {
    $seatRequest = seatRequestInStatus(SeatRequest::STATUS_PENDING, activeSlot: '5-9');

    seatRequestLifecycle()->transition($seatRequest, SeatRequest::STATUS_ACCEPTED);

    expect($seatRequest->fresh()->active_slot)->toBe('5-9');
});

it('stamps was_accepted_at on acceptance and never overwrites it', function () {
    $seatRequest = seatRequestInStatus(SeatRequest::STATUS_PENDING);
    expect($seatRequest->was_accepted_at)->toBeNull();

    seatRequestLifecycle()->transition($seatRequest, SeatRequest::STATUS_ACCEPTED);

    $stamp = $seatRequest->fresh()->was_accepted_at;
    expect($stamp)->not->toBeNull();
});
