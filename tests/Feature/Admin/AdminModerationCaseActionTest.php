<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\ModerationCaseAction;
use App\Models\Trip;
use App\Models\User;

/** Issue an admin token carrying the `admin` ability. */
function adminActionToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

/** A moderation case whose subject is a (real) user. */
function userSubjectCase(?User $user = null): ModerationCase
{
    return ModerationCase::factory()->create([
        'subject_type' => ModerationCase::SUBJECT_USER,
        'subject_id' => ($user ?? User::factory()->create())->id,
    ]);
}

/** @return array<string, mixed> */
function suspendActionPayload(array $overrides = []): array
{
    return array_merge(['reason' => 'unsafe driving reported'], $overrides);
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated suspend-subject request', function () {
    $case = userSubjectCase();
    $this->postJson("/v1/admin/cases/{$case->id}/suspend-subject", suspendActionPayload())
        ->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $case = userSubjectCase();
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/cases/{$case->id}/suspend-subject", suspendActionPayload())
        ->assertForbidden();
});

it('rejects a mobile User token', function () {
    $case = userSubjectCase();
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/cases/{$case->id}/suspend-subject", suspendActionPayload())
        ->assertUnauthorized();
});

// --- happy path: reuse the suspend service + record a linked action --------

it('suspends the case subject and records a linked action', function () {
    $admin = AdminUser::factory()->create();
    $user = User::factory()->create();
    $case = userSubjectCase($user);

    $res = $this->withToken(adminActionToken($admin))
        ->postJson("/v1/admin/cases/{$case->id}/suspend-subject", [
            'reason' => 'repeated harassment reports',
            'until' => now()->addDays(7)->toIso8601String(),
        ])->assertOk();

    // The subject user is actually suspended (reused SuspendUserService).
    expect($user->fresh()->isSuspended())->toBeTrue();

    // The executed action is linked to the case.
    $this->assertDatabaseHas('moderation_case_actions', [
        'moderation_case_id' => $case->id,
        'action' => 'user.suspended',
        'target_type' => 'user',
        'target_id' => $user->id,
        'performed_by_admin_id' => $admin->id,
    ]);

    // The returned case detail carries the action in its ledger.
    $res->assertJsonPath('data.actions.0.action', 'user.suspended')
        ->assertJsonPath('data.actions.0.target_id', $user->id)
        ->assertJsonPath('data.actions.0.performed_by.id', $admin->id);
});

it('revokes the subject user tokens (reused suspend behaviour)', function () {
    $user = User::factory()->create();
    $user->createToken('mobile');
    $case = userSubjectCase($user);

    $this->withToken(adminActionToken())
        ->postJson("/v1/admin/cases/{$case->id}/suspend-subject", suspendActionPayload([
            'until' => now()->addDay()->toIso8601String(),
        ]))->assertOk();

    expect($user->tokens()->count())->toBe(0);
});

// --- subject-type guard ----------------------------------------------------

it('409s when the case subject is not a user', function () {
    $trip = Trip::factory()->create();
    $case = ModerationCase::factory()->create([
        'subject_type' => ModerationCase::SUBJECT_TRIP,
        'subject_id' => $trip->id,
    ]);

    $this->withToken(adminActionToken())
        ->postJson("/v1/admin/cases/{$case->id}/suspend-subject", suspendActionPayload([
            'until' => now()->addDay()->toIso8601String(),
        ]))->assertStatus(409);

    expect(ModerationCaseAction::count())->toBe(0);
});

// --- reused role rule (no duplicated logic) --------------------------------

it('forbids a moderator from a permanent suspension and records nothing', function () {
    $moderator = AdminUser::factory()->create(); // moderator by default
    $case = userSubjectCase();

    // No `until` = permanent → SuspendUserService forbids it for a moderator.
    $this->withToken(adminActionToken($moderator))
        ->postJson("/v1/admin/cases/{$case->id}/suspend-subject", suspendActionPayload())
        ->assertForbidden();

    expect(ModerationCaseAction::count())->toBe(0);
});

it('allows a super_admin permanent suspension', function () {
    $super = AdminUser::factory()->superAdmin()->create();
    $case = userSubjectCase();

    $this->withToken(adminActionToken($super))
        ->postJson("/v1/admin/cases/{$case->id}/suspend-subject", suspendActionPayload())
        ->assertOk();
});

// --- validation (reused SuspendUserRequest) --------------------------------

it('422s when the reason is missing', function () {
    $case = userSubjectCase();
    $this->withToken(adminActionToken())
        ->postJson("/v1/admin/cases/{$case->id}/suspend-subject", [
            'until' => now()->addDay()->toIso8601String(),
        ])->assertStatus(422);
});

it('404s for a missing case', function () {
    $this->withToken(adminActionToken())
        ->postJson('/v1/admin/cases/999999/suspend-subject', suspendActionPayload([
            'until' => now()->addDay()->toIso8601String(),
        ]))->assertNotFound();
});

// --- detail returns the ledger ---------------------------------------------

it('returns the actions ledger on the case detail', function () {
    $user = User::factory()->create();
    $case = userSubjectCase($user);
    ModerationCaseAction::create([
        'moderation_case_id' => $case->id,
        'action' => ModerationCaseAction::ACTION_USER_SUSPENDED,
        'target_type' => 'user',
        'target_id' => $user->id,
        'performed_by_admin_id' => AdminUser::factory()->create()->id,
        'metadata' => ['permanent' => true],
    ]);

    $res = $this->withToken(adminActionToken())->getJson("/v1/admin/cases/{$case->id}")->assertOk();

    $res->assertJsonStructure([
        'data' => [
            'actions' => [['id', 'action', 'target_type', 'target_id', 'performed_by', 'created_at']],
        ],
    ]);
    expect($res->json('data.actions'))->toHaveCount(1)
        ->and($res->json('data.actions.0.action'))->toBe('user.suspended');
});
