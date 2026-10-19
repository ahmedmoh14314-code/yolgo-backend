<?php

declare(strict_types=1);

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use App\Models\User;

/** A super_admin token carrying the `admin` ability. */
function superAdminMgmtToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->superAdmin()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

/** A moderator token carrying the `admin` ability. */
function moderatorMgmtToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization: unauthenticated / wrong-guard --------------------------

it('rejects unauthenticated requests across the admins surface', function () {
    $target = AdminUser::factory()->create();
    $this->getJson('/v1/admin/admins')->assertUnauthorized();
    $this->postJson('/v1/admin/admins')->assertUnauthorized();
    $this->patchJson("/v1/admin/admins/{$target->id}")->assertUnauthorized();
    $this->postJson("/v1/admin/admins/{$target->id}/force-logout")->assertUnauthorized();
});

it('rejects an admin token without the admin ability', function () {
    $token = AdminUser::factory()->superAdmin()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/admins')->assertForbidden();
});

it('rejects a mobile User token', function () {
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/admins')->assertUnauthorized();
});

// --- authorization: the moderator 403 matrix -------------------------------

it('forbids a moderator from every /admins route', function () {
    $target = AdminUser::factory()->create();
    $token = moderatorMgmtToken();

    $this->withToken($token)->getJson('/v1/admin/admins')->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');
    $this->withToken($token)->postJson('/v1/admin/admins', [
        'first_name' => 'A', 'last_name' => 'B', 'email' => 'x@example.com',
        'password' => 'password123', 'role' => 'moderator',
    ])->assertForbidden();
    $this->withToken($token)->patchJson("/v1/admin/admins/{$target->id}", ['is_active' => false])->assertForbidden();
    $this->withToken($token)->postJson("/v1/admin/admins/{$target->id}/force-logout")->assertForbidden();

    // A moderator probe must not mutate anything.
    expect($target->refresh()->is_active)->toBeTrue();
});

it('allows a super_admin to list admins', function () {
    $this->withToken(superAdminMgmtToken())->getJson('/v1/admin/admins')->assertOk();
});

// --- index: shape, pagination, no secrets ----------------------------------

it('paginates with stable meta and never exposes the password', function () {
    AdminUser::factory()->count(20)->create();

    $res = $this->withToken(superAdminMgmtToken())->getJson('/v1/admin/admins')->assertOk();

    $res->assertJsonStructure([
        'data' => [[
            'id', 'first_name', 'last_name', 'full_name', 'email',
            'role', 'is_active', 'last_login_at', 'created_at',
        ]],
        'meta' => ['current_page', 'last_page', 'per_page', 'total'],
    ]);
    expect($res->json('data.0'))->not->toHaveKey('password')
        ->and($res->json('data.0'))->not->toHaveKey('remember_token');
    expect(json_encode($res->json()))->not->toContain('$2y$'); // no bcrypt hash leak
});

// --- store -----------------------------------------------------------------

it('lets a super_admin create an admin and audits it', function () {
    $actor = AdminUser::factory()->superAdmin()->create();

    $res = $this->withToken(superAdminMgmtToken($actor))->postJson('/v1/admin/admins', [
        'first_name' => 'Lina', 'last_name' => 'Admin',
        'email' => 'lina@example.com', 'password' => 'password123', 'role' => 'moderator',
    ])->assertCreated();

    $res->assertJsonPath('data.email', 'lina@example.com')
        ->assertJsonPath('data.role', 'moderator')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.full_name', 'Lina Admin');

    $created = AdminUser::where('email', 'lina@example.com')->sole();
    expect($created->password)->not->toBe('password123')                 // hashed
        ->and(Hash::check('password123', $created->password))->toBeTrue();

    $log = AdminAuditLog::where('action', 'admin.created')->where('target_id', $created->id)->sole();
    expect($log->target_type)->toBe('admin')->and($log->admin_id)->toBe($actor->id);
    // Audit metadata must never carry the new admin's PII (email) or password.
    expect(json_encode($log->metadata))->not->toContain('lina@example.com')
        ->and(json_encode($log->metadata))->not->toContain('password123');
});

it('creates a super_admin when requested', function () {
    $this->withToken(superAdminMgmtToken())->postJson('/v1/admin/admins', [
        'first_name' => 'Sara', 'last_name' => 'Boss',
        'email' => 'sara@example.com', 'password' => 'password123', 'role' => 'super_admin',
    ])->assertCreated()->assertJsonPath('data.role', 'super_admin');
});

it('rejects invalid create payloads', function () {
    $token = superAdminMgmtToken();
    // missing everything
    $this->withToken($token)->postJson('/v1/admin/admins', [])->assertStatus(422);
    // short password
    $this->withToken($token)->postJson('/v1/admin/admins', [
        'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.com',
        'password' => 'short', 'role' => 'moderator',
    ])->assertStatus(422);
    // bad role
    $this->withToken($token)->postJson('/v1/admin/admins', [
        'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.com',
        'password' => 'password123', 'role' => 'wizard',
    ])->assertStatus(422);
});

it('rejects a duplicate email', function () {
    AdminUser::factory()->create(['email' => 'dupe@example.com']);
    $this->withToken(superAdminMgmtToken())->postJson('/v1/admin/admins', [
        'first_name' => 'A', 'last_name' => 'B', 'email' => 'dupe@example.com',
        'password' => 'password123', 'role' => 'moderator',
    ])->assertStatus(422);
});

// --- update: role + is_active ----------------------------------------------

it('changes a role and audits admin.updated', function () {
    $actor = AdminUser::factory()->superAdmin()->create();
    $target = AdminUser::factory()->create(); // moderator

    $this->withToken(superAdminMgmtToken($actor))
        ->patchJson("/v1/admin/admins/{$target->id}", ['role' => 'super_admin'])
        ->assertOk()->assertJsonPath('data.role', 'super_admin');

    expect($target->refresh()->role)->toBe('super_admin');
    expect(AdminAuditLog::where('action', 'admin.updated')->where('target_id', $target->id)->count())->toBe(1);
});

it('disables an admin, revokes their tokens, and audits admin.disabled', function () {
    $target = AdminUser::factory()->create();
    $targetToken = $target->createToken('live', ['admin'])->plainTextToken;

    $this->withToken(superAdminMgmtToken())
        ->patchJson("/v1/admin/admins/{$target->id}", ['is_active' => false])
        ->assertOk()->assertJsonPath('data.is_active', false);

    expect($target->refresh()->is_active)->toBeFalse()
        ->and($target->tokens()->count())->toBe(0);

    // The disabled admin's previously-live token no longer authenticates.
    // forgetGuards() drops the shared in-test guard cache (the disable ran on
    // the same `admin` guard) so the bearer token is re-resolved from scratch.
    $this->app['auth']->forgetGuards();
    $this->withToken($targetToken)->getJson('/v1/admin/me')->assertUnauthorized();

    expect(AdminAuditLog::where('action', 'admin.disabled')->where('target_id', $target->id)->count())->toBe(1);
});

it('re-enables a disabled admin and audits admin.updated', function () {
    $target = AdminUser::factory()->inactive()->create();

    $this->withToken(superAdminMgmtToken())
        ->patchJson("/v1/admin/admins/{$target->id}", ['is_active' => true])
        ->assertOk()->assertJsonPath('data.is_active', true);

    expect($target->refresh()->is_active)->toBeTrue();
    expect(AdminAuditLog::where('action', 'admin.updated')->where('target_id', $target->id)->count())->toBe(1);
});

it('returns 404 when updating a missing admin', function () {
    $this->withToken(superAdminMgmtToken())
        ->patchJson('/v1/admin/admins/999999', ['role' => 'moderator'])
        ->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('rejects an invalid update payload', function () {
    $target = AdminUser::factory()->create();
    $token = superAdminMgmtToken();
    $this->withToken($token)->patchJson("/v1/admin/admins/{$target->id}", ['role' => 'wizard'])->assertStatus(422);
    $this->withToken($token)->patchJson("/v1/admin/admins/{$target->id}", ['is_active' => 'maybe'])->assertStatus(422);
});

// --- self-protection -------------------------------------------------------

it('forbids a super_admin from demoting themselves', function () {
    $actor = AdminUser::factory()->superAdmin()->create();

    $this->withToken(superAdminMgmtToken($actor))
        ->patchJson("/v1/admin/admins/{$actor->id}", ['role' => 'moderator'])
        ->assertStatus(422);

    expect($actor->refresh()->role)->toBe('super_admin'); // unchanged
});

it('forbids a super_admin from disabling themselves', function () {
    $actor = AdminUser::factory()->superAdmin()->create();

    $this->withToken(superAdminMgmtToken($actor))
        ->patchJson("/v1/admin/admins/{$actor->id}", ['is_active' => false])
        ->assertStatus(422);

    expect($actor->refresh()->is_active)->toBeTrue(); // unchanged
});

it('lets a super_admin keep their own role/active on a no-op self update', function () {
    $actor = AdminUser::factory()->superAdmin()->create();

    // Setting the SAME values is not a demotion/disable — allowed.
    $this->withToken(superAdminMgmtToken($actor))
        ->patchJson("/v1/admin/admins/{$actor->id}", ['role' => 'super_admin', 'is_active' => true])
        ->assertOk();
});

// --- force-logout ----------------------------------------------------------

it('force-logs-out an admin, revoking their tokens, and audits it', function () {
    $target = AdminUser::factory()->create();
    $targetToken = $target->createToken('live', ['admin'])->plainTextToken;

    $this->withToken(superAdminMgmtToken())
        ->postJson("/v1/admin/admins/{$target->id}/force-logout")
        ->assertOk();

    expect($target->refresh()->tokens()->count())->toBe(0);
    // Account stays enabled — only the sessions were killed.
    expect($target->is_active)->toBeTrue();
    $this->app['auth']->forgetGuards();
    $this->withToken($targetToken)->getJson('/v1/admin/me')->assertUnauthorized();

    expect(AdminAuditLog::where('action', 'admin.force_logout')->where('target_id', $target->id)->count())->toBe(1);
});

it('returns 404 when force-logging-out a missing admin', function () {
    $this->withToken(superAdminMgmtToken())
        ->postJson('/v1/admin/admins/999999/force-logout')
        ->assertNotFound()->assertJsonPath('error.code', 'not_found');
});
