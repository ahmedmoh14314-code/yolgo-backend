<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function auditLogger(): AuditLogger
{
    return new AuditLogger;
}

it('decomposes the key into entity_type + action and records the row', function () {
    $actor = User::factory()->create();

    auditLogger()->record('trust.transition.seat_request.accepted', 42, $actor->id, [
        'trip_id' => 9,
        'seats_count' => 2,
    ]);

    $row = AuditLog::sole();

    expect($row->entity_type)->toBe('seat_request');
    expect($row->action)->toBe('accepted');
    expect($row->entity_id)->toBe(42);
    expect($row->user_id)->toBe($actor->id);
    expect($row->metadata)->toBe(['trip_id' => 9, 'seats_count' => 2]);
    expect($row->created_at)->not->toBeNull();
});

it('keeps multi-word actions intact when decomposing', function () {
    $actor = User::factory()->create();

    auditLogger()->record('trust.transition.user.email_verified', $actor->id, $actor->id);

    $row = AuditLog::sole();

    expect($row->entity_type)->toBe('user');
    expect($row->action)->toBe('email_verified');
});

it('handles the account_type entity key', function () {
    $actor = User::factory()->create();

    auditLogger()->record('trust.transition.account_type.switched', $actor->id, $actor->id, ['to' => 'driver']);

    $row = AuditLog::sole();

    expect($row->entity_type)->toBe('account_type');
    expect($row->action)->toBe('switched');
    expect($row->metadata)->toBe(['to' => 'driver']);
});

it('stores null metadata when none is supplied', function () {
    $actor = User::factory()->create();

    auditLogger()->record('trust.transition.trip.started', 1, $actor->id);

    expect(AuditLog::sole()->metadata)->toBeNull();
});

it('records a null actor for system-originated events', function () {
    auditLogger()->record('trust.transition.trip.completed', 8, null);

    expect(AuditLog::sole()->user_id)->toBeNull();
});
