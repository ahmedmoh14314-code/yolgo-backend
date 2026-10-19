<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\User;

/** Issue an admin token carrying the `admin` ability. */
function adminInvestigateToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated investigate request', function () {
    $case = ModerationCase::factory()->create();
    $this->postJson("/v1/admin/cases/{$case->id}/investigate")->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $case = ModerationCase::factory()->create();
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/cases/{$case->id}/investigate")->assertForbidden();
});

it('rejects a mobile User token', function () {
    $case = ModerationCase::factory()->create();
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/cases/{$case->id}/investigate")->assertUnauthorized();
});

// --- transition ------------------------------------------------------------

it('moves an open case to investigating and records the action + audit', function () {
    $admin = AdminUser::factory()->create();
    $case = ModerationCase::factory()->create(['status' => ModerationCase::STATUS_OPEN]);

    $this->withToken(adminInvestigateToken($admin))
        ->postJson("/v1/admin/cases/{$case->id}/investigate")
        ->assertOk();

    expect($case->fresh()->status)->toBe(ModerationCase::STATUS_INVESTIGATING);

    $this->assertDatabaseHas('moderation_case_actions', [
        'moderation_case_id' => $case->id,
        'action' => 'case.investigating',
        'target_type' => 'moderation_case',
        'performed_by_admin_id' => $admin->id,
    ]);
    $this->assertDatabaseHas('admin_audit_logs', [
        'admin_id' => $admin->id,
        'action' => 'case.investigating',
        'target_type' => 'moderation_case',
    ]);
});

it('rejects investigating a case that is not open (409)', function () {
    $case = ModerationCase::factory()->create(['status' => ModerationCase::STATUS_RESOLVED]);

    $this->withToken(adminInvestigateToken())
        ->postJson("/v1/admin/cases/{$case->id}/investigate")
        ->assertStatus(409);
});
