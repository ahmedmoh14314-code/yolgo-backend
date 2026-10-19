<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/** Issue an admin token carrying the `admin` ability. */
function adminCaseToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

/** A valid open-case payload (creates a real user subject by default). */
function validCasePayload(array $overrides = []): array
{
    return array_merge([
        'subject_type' => ModerationCase::SUBJECT_USER,
        'subject_id' => User::factory()->create()->id,
        'category' => 'safety',
        'summary' => 'Rider reported unsafe driving on the highway.',
        'source' => ModerationCase::SOURCE_SUPPORT_EMAIL,
    ], $overrides);
}

/** @return array<int, string> the `field` of every validation detail */
function caseErrorFields(TestResponse $res): array
{
    return collect($res->json('error.details'))->pluck('field')->all();
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated open-case request', function () {
    $this->postJson('/v1/admin/cases', validCasePayload())->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->postJson('/v1/admin/cases', validCasePayload())->assertForbidden();
});

it('rejects a mobile User token', function () {
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->postJson('/v1/admin/cases', validCasePayload())->assertUnauthorized();
});

// --- happy path ------------------------------------------------------------

it('opens a case about a user — 201, persisted, audited, status open', function () {
    $admin = AdminUser::factory()->create();
    $user = User::factory()->create();

    $res = $this->withToken(adminCaseToken($admin))->postJson('/v1/admin/cases', [
        'subject_type' => 'user',
        'subject_id' => $user->id,
        'category' => 'harassment_inappropriate',
        'summary' => 'Multiple riders complained about inappropriate messages.',
        'source' => 'support_email',
    ])->assertCreated();

    $res->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.subject_type', 'user')
        ->assertJsonPath('data.subject_id', $user->id)
        ->assertJsonPath('data.opened_by.id', $admin->id);

    $this->assertDatabaseHas('moderation_cases', [
        'subject_type' => 'user',
        'subject_id' => $user->id,
        'category' => 'harassment_inappropriate',
        'status' => 'open',
        'opened_by_admin_id' => $admin->id,
    ]);

    $this->assertDatabaseHas('admin_audit_logs', [
        'admin_id' => $admin->id,
        'action' => 'case.opened',
        'target_type' => 'moderation_case',
    ]);
});

it('opens a case about a trip', function () {
    $trip = Trip::factory()->create();

    $this->withToken(adminCaseToken())->postJson('/v1/admin/cases', validCasePayload([
        'subject_type' => 'trip',
        'subject_id' => $trip->id,
    ]))->assertCreated()
        ->assertJsonPath('data.subject_type', 'trip')
        ->assertJsonPath('data.subject_id', $trip->id);
});

it('defaults the source to proactive when omitted', function () {
    $user = User::factory()->create();

    $this->withToken(adminCaseToken())->postJson('/v1/admin/cases', [
        'subject_type' => 'user',
        'subject_id' => $user->id,
        'category' => 'other',
        'summary' => 'Proactive review of suspicious activity.',
    ])->assertCreated()->assertJsonPath('data.source', 'proactive');
});

// --- validation ------------------------------------------------------------

it('422s on a non-existent subject', function () {
    $res = $this->withToken(adminCaseToken())->postJson('/v1/admin/cases', validCasePayload([
        'subject_id' => 999999,
    ]))->assertStatus(422);

    expect(caseErrorFields($res))->toContain('subject_id');
});

it('422s on a subject_type not yet in the allowlist', function () {
    $res = $this->withToken(adminCaseToken())->postJson('/v1/admin/cases', validCasePayload([
        'subject_type' => 'vehicle',
    ]))->assertStatus(422);

    expect(caseErrorFields($res))->toContain('subject_type');
});

it('422s on an unknown category', function () {
    $res = $this->withToken(adminCaseToken())->postJson('/v1/admin/cases', validCasePayload([
        'category' => 'wizardry',
    ]))->assertStatus(422);

    expect(caseErrorFields($res))->toContain('category');
});

it('422s when the summary is missing or too short', function () {
    $token = adminCaseToken();

    $this->withToken($token)->postJson('/v1/admin/cases', validCasePayload(['summary' => '']))
        ->assertStatus(422);
    $this->withToken($token)->postJson('/v1/admin/cases', validCasePayload(['summary' => 'ab']))
        ->assertStatus(422);
});

it('422s on an unknown source', function () {
    $res = $this->withToken(adminCaseToken())->postJson('/v1/admin/cases', validCasePayload([
        'source' => 'carrier_pigeon',
    ]))->assertStatus(422);

    expect(caseErrorFields($res))->toContain('source');
});
