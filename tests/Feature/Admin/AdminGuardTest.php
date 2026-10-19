<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\User;

it('authenticates an AdminUser token on /v1/admin/me', function () {
    $admin = AdminUser::factory()->create();
    $token = $admin->createToken('test', ['admin'])->plainTextToken;

    $this->withToken($token)
        ->getJson('/v1/admin/me')
        ->assertOk()
        ->assertJsonPath('data.id', $admin->id)
        ->assertJsonPath('data.email', $admin->email)
        ->assertJsonPath('data.role', 'moderator');
});

it('rejects an unauthenticated request to /v1/admin/me', function () {
    $this->getJson('/v1/admin/me')->assertUnauthorized();
});

it('rejects a mobile User token on /v1/admin/me (forward isolation)', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $this->withToken($token)
        ->getJson('/v1/admin/me')
        ->assertUnauthorized();
});

it('rejects an AdminUser token on a mobile route (reverse isolation)', function () {
    // The explicit `sanctum` guard pins mobile tokens to the `users` provider,
    // so an AdminUser token must NOT authenticate /v1/auth/me.
    $admin = AdminUser::factory()->create();
    $token = $admin->createToken('admin', ['admin'])->plainTextToken;

    $this->withToken($token)
        ->getJson('/v1/auth/me')
        ->assertUnauthorized();
});

it('rejects an AdminUser token that lacks the `admin` ability', function () {
    // A valid admin token but with NO abilities must not reach admin routes —
    // abilities:admin enforces the ability, not just a valid admin token.
    $admin = AdminUser::factory()->create();
    $token = $admin->createToken('no-ability', [])->plainTextToken;

    $this->withToken($token)
        ->getJson('/v1/admin/me')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');
});

it('rejects an AdminUser token whose ability is not `admin`', function () {
    $admin = AdminUser::factory()->create();
    $token = $admin->createToken('other', ['something-else'])->plainTextToken;

    $this->withToken($token)
        ->getJson('/v1/admin/me')
        ->assertForbidden();
});
