<?php

declare(strict_types=1);

use App\Models\AdminUser;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // A throwaway route guarded by the role middleware — exercises
    // EnsureAdminRole without waiting for a real super_admin-only endpoint
    // (those arrive in later phases).
    Route::middleware(['auth:admin', 'admin.role:super_admin'])
        ->get('/v1/admin/_role_probe', fn () => response()->json(['ok' => true]));
});

it('allows a super_admin through admin.role:super_admin', function () {
    $admin = AdminUser::factory()->superAdmin()->create();
    $token = $admin->createToken('t', ['admin'])->plainTextToken;

    $this->withToken($token)
        ->getJson('/v1/admin/_role_probe')
        ->assertOk()
        ->assertJsonPath('ok', true);
});

it('forbids a moderator from a super_admin-only route', function () {
    $admin = AdminUser::factory()->create(); // moderator by default
    $token = $admin->createToken('t', ['admin'])->plainTextToken;

    $this->withToken($token)
        ->getJson('/v1/admin/_role_probe')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');
});
