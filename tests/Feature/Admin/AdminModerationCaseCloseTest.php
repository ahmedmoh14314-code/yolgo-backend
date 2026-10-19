<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\User;

/** Issue an admin token carrying the `admin` ability. */
function adminCloseToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization (resolve) -----------------------------------------------

it('rejects an unauthenticated resolve request', function () {
    $case = ModerationCase::factory()->create();
    $this->postJson("/v1/admin/cases/{$case->id}/resolve", ['reason' => 'handled'])
        ->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $case = ModerationCase::factory()->create();
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/cases/{$case->id}/resolve", ['reason' => 'handled'])
        ->assertForbidden();
});

it('rejects a mobile User token', function () {
    $case = ModerationCase::factory()->create();
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/cases/{$case->id}/resolve", ['reason' => 'handled'])
        ->assertUnauthorized();
});

// --- resolve ---------------------------------------------------------------

it('resolves an open case, updates status, and records a linked action', function () {
    $admin = AdminUser::factory()->create();
    $case = ModerationCase::factory()->create(['status' => ModerationCase::STATUS_OPEN]);

    $res = $this->withToken(adminCloseToken($admin))
        ->postJson("/v1/admin/cases/{$case->id}/resolve", ['reason' => 'user suspended, closing'])
        ->assertOk();

    expect($case->fresh()->status)->toBe(ModerationCase::STATUS_RESOLVED);

    $this->assertDatabaseHas('moderation_case_actions', [
        'moderation_case_id' => $case->id,
        'action' => 'case.resolved',
        'target_type' => 'moderation_case',
        'performed_by_admin_id' => $admin->id,
    ]);
    $this->assertDatabaseHas('admin_audit_logs', [
        'admin_id' => $admin->id,
        'action' => 'case.resolved',
        'target_type' => 'moderation_case',
    ]);
    $res->assertJsonPath('data.status', 'resolved')
        ->assertJsonPath('data.actions.0.action', 'case.resolved');
});

// --- dismiss ---------------------------------------------------------------

it('dismisses an open case and updates status', function () {
    $case = ModerationCase::factory()->create(['status' => ModerationCase::STATUS_OPEN]);

    $res = $this->withToken(adminCloseToken())
        ->postJson("/v1/admin/cases/{$case->id}/dismiss", ['reason' => 'invalid report'])
        ->assertOk();

    expect($case->fresh()->status)->toBe(ModerationCase::STATUS_DISMISSED);
    $this->assertDatabaseHas('moderation_case_actions', [
        'moderation_case_id' => $case->id,
        'action' => 'case.dismissed',
    ]);
    $res->assertJsonPath('data.status', 'dismissed');
});

// --- already closed → 409 --------------------------------------------------

it('409s when resolving an already-closed case', function () {
    $case = ModerationCase::factory()->create(['status' => ModerationCase::STATUS_RESOLVED]);
    $this->withToken(adminCloseToken())
        ->postJson("/v1/admin/cases/{$case->id}/resolve", ['reason' => 'valid reason'])
        ->assertStatus(409);
});

it('409s when dismissing an already-closed case', function () {
    $case = ModerationCase::factory()->create(['status' => ModerationCase::STATUS_DISMISSED]);
    $this->withToken(adminCloseToken())
        ->postJson("/v1/admin/cases/{$case->id}/dismiss", ['reason' => 'valid reason'])
        ->assertStatus(409);
});

// --- validation ------------------------------------------------------------

it('422s when the reason is missing on resolve', function () {
    $case = ModerationCase::factory()->create();
    $this->withToken(adminCloseToken())
        ->postJson("/v1/admin/cases/{$case->id}/resolve", [])
        ->assertStatus(422);
});

it('404s for a missing case', function () {
    $this->withToken(adminCloseToken())
        ->postJson('/v1/admin/cases/999999/resolve', ['reason' => 'valid reason'])
        ->assertNotFound();
});
