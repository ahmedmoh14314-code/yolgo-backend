<?php

declare(strict_types=1);

use App\Models\AdminUser;

it('revokes the current token on logout', function () {
    $admin = AdminUser::factory()->create();
    $token = $admin->createToken('admin-panel', ['admin'])->plainTextToken;

    $this->withToken($token)->postJson('/v1/admin/auth/logout')->assertNoContent();

    // The token is now dead, and the admin has zero live tokens.
    $this->withToken($token)->getJson('/v1/admin/me')->assertUnauthorized();
    expect($admin->fresh()->tokens()->count())->toBe(0);
});

it('requires authentication to log out', function () {
    $this->postJson('/v1/admin/auth/logout')->assertUnauthorized();
});
