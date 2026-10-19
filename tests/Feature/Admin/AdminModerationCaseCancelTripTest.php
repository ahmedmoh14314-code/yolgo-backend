<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\ModerationCaseAction;
use App\Models\Trip;
use App\Models\User;

/** Issue an admin token carrying the `admin` ability. */
function adminCancelToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

/** A moderation case whose subject is a (real) trip. */
function tripSubjectCase(?Trip $trip = null): ModerationCase
{
    return ModerationCase::factory()->create([
        'subject_type' => ModerationCase::SUBJECT_TRIP,
        'subject_id' => ($trip ?? Trip::factory()->create())->id,
    ]);
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated cancel-trip request', function () {
    $case = tripSubjectCase();
    $this->postJson("/v1/admin/cases/{$case->id}/cancel-trip", ['reason' => 'unsafe trip'])
        ->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $case = tripSubjectCase();
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/cases/{$case->id}/cancel-trip", ['reason' => 'unsafe trip'])
        ->assertForbidden();
});

it('rejects a mobile User token', function () {
    $case = tripSubjectCase();
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/cases/{$case->id}/cancel-trip", ['reason' => 'unsafe trip'])
        ->assertUnauthorized();
});

// --- happy path: reuse the cancellation core + record a linked action ------

it('cancels the case subject trip and records a linked action', function () {
    $admin = AdminUser::factory()->create();
    $trip = Trip::factory()->create(['status' => Trip::STATUS_PUBLISHED]);
    $case = tripSubjectCase($trip);

    $res = $this->withToken(adminCancelToken($admin))
        ->postJson("/v1/admin/cases/{$case->id}/cancel-trip", ['reason' => 'overcrowded, unsafe trip'])
        ->assertOk();

    // The trip is actually cancelled (reused TripService::applyCancellation).
    expect($trip->fresh()->status)->toBe(Trip::STATUS_CANCELLED);

    // The executed action is linked to the case.
    $this->assertDatabaseHas('moderation_case_actions', [
        'moderation_case_id' => $case->id,
        'action' => 'trip.cancelled',
        'target_type' => 'trip',
        'target_id' => $trip->id,
        'performed_by_admin_id' => $admin->id,
    ]);

    // Admin audit row written by AdminTripCancelService.
    $this->assertDatabaseHas('admin_audit_logs', [
        'admin_id' => $admin->id,
        'action' => 'trip.cancelled',
        'target_type' => 'trip',
    ]);

    $res->assertJsonPath('data.actions.0.action', 'trip.cancelled')
        ->assertJsonPath('data.actions.0.target_id', $trip->id);
});

// --- subject-type guard ----------------------------------------------------

it('409s when the case subject is not a trip', function () {
    $user = User::factory()->create();
    $case = ModerationCase::factory()->create([
        'subject_type' => ModerationCase::SUBJECT_USER,
        'subject_id' => $user->id,
    ]);

    $this->withToken(adminCancelToken())
        ->postJson("/v1/admin/cases/{$case->id}/cancel-trip", ['reason' => 'valid reason'])
        ->assertStatus(409);

    expect(ModerationCaseAction::count())->toBe(0);
});

// --- reused status guards (no duplicated logic) ----------------------------

it('409s when the trip is already cancelled (reused guard)', function () {
    $trip = Trip::factory()->create(['status' => Trip::STATUS_CANCELLED]);
    $case = tripSubjectCase($trip);

    $this->withToken(adminCancelToken())
        ->postJson("/v1/admin/cases/{$case->id}/cancel-trip", ['reason' => 'valid reason'])
        ->assertStatus(409);

    expect(ModerationCaseAction::count())->toBe(0);
});

it('409s when the trip is in progress (reused guard)', function () {
    $trip = Trip::factory()->create(['status' => Trip::STATUS_IN_PROGRESS]);
    $case = tripSubjectCase($trip);

    $this->withToken(adminCancelToken())
        ->postJson("/v1/admin/cases/{$case->id}/cancel-trip", ['reason' => 'valid reason'])
        ->assertStatus(409);
});

// --- validation ------------------------------------------------------------

it('422s when the reason is missing', function () {
    $case = tripSubjectCase();
    $this->withToken(adminCancelToken())
        ->postJson("/v1/admin/cases/{$case->id}/cancel-trip", [])
        ->assertStatus(422);
});

it('404s for a missing case', function () {
    $this->withToken(adminCancelToken())
        ->postJson('/v1/admin/cases/999999/cancel-trip', ['reason' => 'valid reason'])
        ->assertNotFound();
});
