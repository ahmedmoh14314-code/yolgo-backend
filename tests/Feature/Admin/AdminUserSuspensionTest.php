<?php

declare(strict_types=1);

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;

/** Admin token with the `admin` ability (moderator by default). */
function suspensionToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

function superAdminToken(): string
{
    return AdminUser::factory()->superAdmin()->create()->createToken('t', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects unauthenticated suspend/unsuspend', function () {
    $user = User::factory()->create();
    $this->postJson("/v1/admin/users/{$user->id}/suspend")->assertUnauthorized();
    $this->postJson("/v1/admin/users/{$user->id}/unsuspend")->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $user = User::factory()->create();
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/users/{$user->id}/suspend", ['reason' => 'spam'])
        ->assertForbidden();
});

it('rejects a mobile User token', function () {
    $user = User::factory()->create();
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->postJson("/v1/admin/users/{$user->id}/suspend", ['reason' => 'spam'])
        ->assertUnauthorized();
});

// --- role rules ------------------------------------------------------------

it('lets a moderator apply a temporary suspension', function () {
    $user = User::factory()->create();
    $this->withToken(suspensionToken())
        ->postJson("/v1/admin/users/{$user->id}/suspend", [
            'reason' => 'harassment reports',
            'until' => now()->addDays(7)->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('data.is_suspended', true);

    expect($user->refresh()->isSuspended())->toBeTrue()
        ->and($user->suspended_until)->not->toBeNull();
});

it('forbids a moderator from applying a permanent suspension', function () {
    $user = User::factory()->create();
    $this->withToken(suspensionToken())
        ->postJson("/v1/admin/users/{$user->id}/suspend", ['reason' => 'severe abuse'])
        ->assertForbidden();

    // The role check runs before any DB write — the user stays un-suspended.
    expect($user->refresh()->suspended_at)->toBeNull();
});

it('lets a super_admin apply a temporary suspension', function () {
    $user = User::factory()->create();
    $this->withToken(superAdminToken())
        ->postJson("/v1/admin/users/{$user->id}/suspend", [
            'reason' => 'temp', 'until' => now()->addDay()->toIso8601String(),
        ])->assertOk();
    expect($user->refresh()->isSuspended())->toBeTrue();
});

it('lets a super_admin apply a permanent suspension', function () {
    $user = User::factory()->create();
    $this->withToken(superAdminToken())
        ->postJson("/v1/admin/users/{$user->id}/suspend", ['reason' => 'permanent ban'])
        ->assertOk()->assertJsonPath('data.is_suspended', true);

    $user->refresh();
    expect($user->isSuspended())->toBeTrue()->and($user->suspended_until)->toBeNull();
});

it('lets both moderator and super_admin unsuspend', function () {
    foreach ([suspensionToken(), superAdminToken()] as $token) {
        $user = User::factory()->create();
        // Seed an active suspension directly.
        $user->forceFill(['suspended_at' => now(), 'suspension_reason' => 'x'])->save();

        $this->withToken($token)->postJson("/v1/admin/users/{$user->id}/unsuspend")
            ->assertOk()->assertJsonPath('data.is_suspended', false);
        expect($user->refresh()->suspended_at)->toBeNull();
    }
});

// --- not found + validation ------------------------------------------------

it('returns 404 for a missing user', function () {
    // Valid payload so validation passes and the controller's findOrFail runs.
    $this->withToken(suspensionToken())->postJson('/v1/admin/users/999999/suspend', ['reason' => 'valid reason'])
        ->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('returns 422 for invalid payloads', function () {
    $user = User::factory()->create();
    $token = suspensionToken();
    $this->withToken($token)->postJson("/v1/admin/users/{$user->id}/suspend", [])->assertStatus(422);
    $this->withToken($token)->postJson("/v1/admin/users/{$user->id}/suspend", ['reason' => 'ab'])->assertStatus(422);
    $this->withToken($token)->postJson("/v1/admin/users/{$user->id}/suspend", [
        'reason' => 'valid reason', 'until' => now()->subDay()->toIso8601String(),
    ])->assertStatus(422);
});

it('returns 409 when unsuspending a user who is not suspended', function () {
    $user = User::factory()->create();
    $this->withToken(suspensionToken())->postJson("/v1/admin/users/{$user->id}/unsuspend")
        ->assertStatus(409)->assertJsonPath('error.code', 'state_conflict');
});

// --- state -----------------------------------------------------------------

it('sets all suspension fields on suspend', function () {
    $user = User::factory()->create();
    $admin = AdminUser::factory()->superAdmin()->create();

    $this->withToken($admin->createToken('t', ['admin'])->plainTextToken)
        ->postJson("/v1/admin/users/{$user->id}/suspend", [
            'reason' => 'fraud', 'until' => now()->addDays(3)->toIso8601String(), 'note' => 'internal detail',
        ])->assertOk();

    $user->refresh();
    expect($user->suspended_at)->not->toBeNull()
        ->and($user->suspended_until)->not->toBeNull()
        ->and($user->suspended_by_admin_id)->toBe($admin->id)
        ->and($user->suspension_reason)->toBe('fraud')
        ->and($user->suspension_note)->toBe('internal detail');
});

it('updates fields and writes a fresh audit row on re-suspend', function () {
    $user = User::factory()->create();
    $token = superAdminToken();

    $this->withToken($token)->postJson("/v1/admin/users/{$user->id}/suspend", ['reason' => 'first'])->assertOk();
    $this->withToken($token)->postJson("/v1/admin/users/{$user->id}/suspend", [
        'reason' => 'second', 'until' => now()->addDay()->toIso8601String(),
    ])->assertOk();

    expect($user->refresh()->suspension_reason)->toBe('second')
        ->and($user->suspended_until)->not->toBeNull()
        ->and(AdminAuditLog::where('action', 'user.suspended')->where('target_id', $user->id)->count())->toBe(2);
});

it('clears current-state fields on unsuspend', function () {
    $user = User::factory()->create();
    $user->forceFill([
        'suspended_at' => now(), 'suspended_until' => now()->addDay(),
        'suspended_by_admin_id' => AdminUser::factory()->create()->id,
        'suspension_reason' => 'x', 'suspension_note' => 'y',
    ])->save();

    $this->withToken(suspensionToken())->postJson("/v1/admin/users/{$user->id}/unsuspend")->assertOk();

    $user->refresh();
    expect($user->suspended_at)->toBeNull()
        ->and($user->suspended_until)->toBeNull()
        ->and($user->suspended_by_admin_id)->toBeNull()
        ->and($user->suspension_reason)->toBeNull()
        ->and($user->suspension_note)->toBeNull();
});

it('treats a permanent suspension as active and a lapsed temporary one as inactive (lazy)', function () {
    $permanent = User::factory()->create();
    $permanent->forceFill(['suspended_at' => now(), 'suspended_until' => null])->save();

    $future = User::factory()->create();
    $future->forceFill(['suspended_at' => now(), 'suspended_until' => now()->addDay()])->save();

    $lapsed = User::factory()->create();
    $lapsed->forceFill(['suspended_at' => now()->subDays(5), 'suspended_until' => now()->subDay()])->save();

    expect($permanent->isSuspended())->toBeTrue()
        ->and($future->isSuspended())->toBeTrue()
        ->and($lapsed->isSuspended())->toBeFalse();
});

// --- token revocation ------------------------------------------------------

it('deletes the user tokens on suspend and invalidates the old token', function () {
    $user = User::factory()->create();
    $oldToken = $user->createToken('mobile')->plainTextToken;

    $this->withToken(superAdminToken())
        ->postJson("/v1/admin/users/{$user->id}/suspend", ['reason' => 'ban'])->assertOk();

    // Tokens are gone in the DB...
    expect($user->tokens()->count())->toBe(0);
    // ...and the old token no longer authenticates. (First use of this token in
    // the test is AFTER deletion, so the shared-container sanctum guard has no
    // cached user — mirrors a fresh production request.)
    $this->withToken($oldToken)->getJson('/v1/auth/me')->assertUnauthorized();
});

// --- audit -----------------------------------------------------------------

it('writes exactly one audit row per action with safe metadata', function () {
    $user = User::factory()->create(['email' => 'target@example.com', 'phone' => '+905300000999']);
    $token = superAdminToken();

    $this->withToken($token)->postJson("/v1/admin/users/{$user->id}/suspend", [
        'reason' => 'fraud', 'note' => 'internal',
    ])->assertOk();
    $this->withToken($token)->postJson("/v1/admin/users/{$user->id}/unsuspend", ['reason' => 'appeal granted'])->assertOk();

    $suspendLog = AdminAuditLog::where('action', 'user.suspended')->where('target_id', $user->id)->sole();
    $unsuspendLog = AdminAuditLog::where('action', 'user.unsuspended')->where('target_id', $user->id)->sole();

    expect($suspendLog->target_type)->toBe('user')
        ->and($suspendLog->metadata['reason'])->toBe('fraud')
        ->and($suspendLog->metadata['permanent'])->toBeTrue()
        ->and($unsuspendLog->metadata['reason'])->toBe('appeal granted');

    // No PII (email/phone/note text) in the audit metadata.
    $blob = json_encode([$suspendLog->metadata, $unsuspendLog->metadata]);
    expect($blob)->not->toContain('target@example.com')
        ->and($blob)->not->toContain('+905300000999')
        ->and($blob)->not->toContain('internal');
});

// --- admin resource exposure ----------------------------------------------

it('exposes is_suspended + a suspended filter on the users list', function () {
    $suspended = User::factory()->create();
    $suspended->forceFill(['suspended_at' => now(), 'suspension_reason' => 'x'])->save();
    $active = User::factory()->create();

    $token = suspensionToken();
    $res = $this->withToken($token)->getJson('/v1/admin/users?suspended=1')->assertOk();
    $ids = collect($res->json('data'))->pluck('id')->all();
    expect($ids)->toContain($suspended->id)->not->toContain($active->id);
    expect(collect($res->json('data'))->firstWhere('id', $suspended->id)['is_suspended'])->toBeTrue();

    $res0 = $this->withToken($token)->getJson('/v1/admin/users?suspended=0')->assertOk();
    expect(collect($res0->json('data'))->pluck('id')->all())
        ->toContain($active->id)->not->toContain($suspended->id);
});

it('exposes the suspension block (with note + suspended_by) on admin user detail', function () {
    $admin = AdminUser::factory()->superAdmin()->create(['first_name' => 'Mod', 'last_name' => 'One']);
    $user = User::factory()->create();
    $this->withToken($admin->createToken('t', ['admin'])->plainTextToken)
        ->postJson("/v1/admin/users/{$user->id}/suspend", ['reason' => 'fraud', 'note' => 'secret note'])->assertOk();

    $res = $this->withToken(suspensionToken())->getJson("/v1/admin/users/{$user->id}")->assertOk();

    $res->assertJsonPath('data.suspension.is_suspended', true)
        ->assertJsonPath('data.suspension.reason', 'fraud')
        ->assertJsonPath('data.suspension.note', 'secret note')
        ->assertJsonPath('data.suspension.suspended_by.full_name', 'Mod One');
});

it('exposes a suspension block WITHOUT the note on admin driver detail', function () {
    $driver = User::factory()->driver()->create();
    Vehicle::factory()->for($driver)->create();
    $driver->forceFill(['suspended_at' => now(), 'suspension_reason' => 'r', 'suspension_note' => 'hidden'])->save();

    $res = $this->withToken(suspensionToken())->getJson("/v1/admin/drivers/{$driver->id}")->assertOk();

    $res->assertJsonPath('data.suspension.is_suspended', true)
        ->assertJsonPath('data.suspension.reason', 'r');
    expect($res->json('data.suspension'))->not->toHaveKey('note');
    expect(json_encode($res->json()))->not->toContain('hidden');
});

it('flags is_suspended on the trip detail driver block', function () {
    $driver = User::factory()->driver()->create();
    $driver->forceFill(['suspended_at' => now(), 'suspension_reason' => 'r'])->save();
    $trip = Trip::factory()->create(['driver_id' => $driver->id]);

    $this->withToken(suspensionToken())->getJson("/v1/admin/trips/{$trip->id}")
        ->assertOk()->assertJsonPath('data.driver.is_suspended', true);
});
