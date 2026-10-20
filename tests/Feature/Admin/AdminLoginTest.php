<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

it('logs in a valid admin and returns token + expiry + admin', function () {
    $admin = AdminUser::factory()->create([
        'email' => 'a@yolgo.test',
        'password' => 'secret12345',
    ]);

    $res = $this->postJson('/v1/admin/auth/login', [
        'email' => 'a@yolgo.test',
        'password' => 'secret12345',
    ]);

    $res->assertOk()
        ->assertJsonStructure(['data' => ['token', 'expires_at', 'admin' => ['id', 'email', 'role']]])
        ->assertJsonPath('data.admin.id', $admin->id)
        ->assertJsonPath('data.admin.role', 'moderator');

    // The issued token carries the `admin` ability and an ~8h expiry.
    $token = PersonalAccessToken::findToken($res->json('data.token'));
    expect($token)->not->toBeNull()
        ->and($token->can('admin'))->toBeTrue()
        ->and($token->expires_at)->not->toBeNull()
        ->and($token->expires_at->gt(now()->addHours(7)))->toBeTrue()
        ->and($token->expires_at->lt(now()->addHours(9)))->toBeTrue();

    expect($admin->fresh()->last_login_at)->not->toBeNull();
});

it('rejects a wrong password with a generic 401', function () {
    AdminUser::factory()->create(['email' => 'a@yolgo.test', 'password' => 'secret12345']);

    $this->postJson('/v1/admin/auth/login', ['email' => 'a@yolgo.test', 'password' => 'WRONGpassword'])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('returns an identical response for an unknown email (no enumeration)', function () {
    AdminUser::factory()->create(['email' => 'a@yolgo.test', 'password' => 'secret12345']);

    $unknown = $this->postJson('/v1/admin/auth/login', ['email' => 'nobody@yolgo.test', 'password' => 'whatever123']);
    $wrong = $this->postJson('/v1/admin/auth/login', ['email' => 'a@yolgo.test', 'password' => 'WRONGpassword']);

    $unknown->assertUnauthorized();
    $wrong->assertUnauthorized();
    expect($unknown->json('error'))->toBe($wrong->json('error'));
});

it('rejects a disabled admin with 403 account_disabled — only after valid creds', function () {
    AdminUser::factory()->inactive()->create(['email' => 'off@yolgo.test', 'password' => 'secret12345']);

    $this->postJson('/v1/admin/auth/login', ['email' => 'off@yolgo.test', 'password' => 'secret12345'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'account_disabled');
});

it('does not reveal disabled status when the password is also wrong', function () {
    AdminUser::factory()->inactive()->create(['email' => 'off@yolgo.test', 'password' => 'secret12345']);

    // Wrong password on a disabled account → generic 401, never account_disabled.
    $this->postJson('/v1/admin/auth/login', ['email' => 'off@yolgo.test', 'password' => 'WRONG'])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('enforces single-session: a new login revokes the previous token', function () {
    $admin = AdminUser::factory()->create(['email' => 'a@yolgo.test', 'password' => 'secret12345']);

    $first = $this->postJson('/v1/admin/auth/login', ['email' => 'a@yolgo.test', 'password' => 'secret12345'])
        ->json('data.token');
    $second = $this->postJson('/v1/admin/auth/login', ['email' => 'a@yolgo.test', 'password' => 'secret12345'])
        ->json('data.token');

    // Assert revocation at the DB level (the auth guard caches the resolved
    // user across requests within a single test, so hitting /me with the old
    // token would give a misleading 200 — the DB is the source of truth).
    // Exactly one live token survives, and it is the SECOND one.
    expect($admin->fresh()->tokens()->count())->toBe(1)
        ->and(PersonalAccessToken::findToken($first))->toBeNull()
        ->and(PersonalAccessToken::findToken($second))->not->toBeNull();

    // The new token authenticates (first/only guard resolution in this test).
    $this->withToken($second)->getJson('/v1/admin/me')->assertOk();
});

it('does not let a mobile User log into the admin panel', function () {
    User::factory()->create(['email' => 'rider@yolgo.test', 'password' => 'secret12345']);

    $this->postJson('/v1/admin/auth/login', ['email' => 'rider@yolgo.test', 'password' => 'secret12345'])
        ->assertUnauthorized();
});

it('throttles admin login via the admin-auth limiter', function () {
    AdminUser::factory()->create(['email' => 'a@yolgo.test', 'password' => 'secret12345']);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/v1/admin/auth/login', ['email' => 'a@yolgo.test', 'password' => 'WRONG']);
    }

    $this->postJson('/v1/admin/auth/login', ['email' => 'a@yolgo.test', 'password' => 'WRONG'])
        ->assertStatus(429);
});
