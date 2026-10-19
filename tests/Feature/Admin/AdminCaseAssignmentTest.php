<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\User;

/** Issue an admin token carrying the `admin` ability. */
function adminAssignToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated assign request', function () {
    $case = ModerationCase::factory()->create();
    $this->postJson("/v1/admin/cases/{$case->id}/assign")->assertUnauthorized();
});

it('rejects a mobile User token', function () {
    $case = ModerationCase::factory()->create();
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/cases/{$case->id}/assign")->assertUnauthorized();
});

// --- assign / unassign -----------------------------------------------------

it('self-assigns the case to the acting admin (no body) and audits', function () {
    $admin = AdminUser::factory()->create();
    $case = ModerationCase::factory()->create();

    $res = $this->withToken(adminAssignToken($admin))
        ->postJson("/v1/admin/cases/{$case->id}/assign")
        ->assertOk();

    $res->assertJsonPath('data.assigned_to.id', $admin->id);
    expect($case->fresh()->assigned_admin_id)->toBe($admin->id);

    $this->assertDatabaseHas('admin_audit_logs', [
        'admin_id' => $admin->id,
        'action' => 'case.assigned',
        'target_type' => 'moderation_case',
    ]);
});

it('assigns the case to another admin by id', function () {
    $actor = AdminUser::factory()->create();
    $other = AdminUser::factory()->create();
    $case = ModerationCase::factory()->create();

    $this->withToken(adminAssignToken($actor))
        ->postJson("/v1/admin/cases/{$case->id}/assign", ['assignee_id' => $other->id])
        ->assertOk()
        ->assertJsonPath('data.assigned_to.id', $other->id);

    expect($case->fresh()->assigned_admin_id)->toBe($other->id);
});

it('rejects assigning to a non-existent admin (422)', function () {
    $case = ModerationCase::factory()->create();
    $this->withToken(adminAssignToken())
        ->postJson("/v1/admin/cases/{$case->id}/assign", ['assignee_id' => 999999])
        ->assertStatus(422);
});

it('unassigns the case and audits', function () {
    $admin = AdminUser::factory()->create();
    $case = ModerationCase::factory()->create(['assigned_admin_id' => $admin->id]);

    $this->withToken(adminAssignToken($admin))
        ->postJson("/v1/admin/cases/{$case->id}/unassign")
        ->assertOk()
        ->assertJsonPath('data.assigned_to', null);

    expect($case->fresh()->assigned_admin_id)->toBeNull();
    $this->assertDatabaseHas('admin_audit_logs', [
        'admin_id' => $admin->id,
        'action' => 'case.unassigned',
        'target_type' => 'moderation_case',
    ]);
});
