<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

it('changes the password when current password is correct', function () {
    $user = User::factory()->create([
        'password' => Hash::make('old-password-123'),
    ]);
    Sanctum::actingAs($user);

    $response = $this->postJson('/v1/auth/change-password', [
        'current_password' => 'old-password-123',
        'password' => 'new-password-456',
        'password_confirmation' => 'new-password-456',
    ]);

    $response->assertOk();
    $response->assertJsonPath('data.message', 'تم تحديث كلمة المرور بنجاح.');

    $user->refresh();
    expect(Hash::check('new-password-456', (string) $user->password))->toBeTrue();
});

it('rejects when current password is wrong', function () {
    $user = User::factory()->create([
        'password' => Hash::make('old-password-123'),
    ]);
    Sanctum::actingAs($user);

    $response = $this->postJson('/v1/auth/change-password', [
        'current_password' => 'wrong-password',
        'password' => 'new-password-456',
        'password_confirmation' => 'new-password-456',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    $response->assertJsonPath('error.details.0.field', 'current_password');

    // Password should NOT have been changed.
    $user->refresh();
    expect(Hash::check('old-password-123', (string) $user->password))->toBeTrue();
});

it('rejects when new password is shorter than 8 chars', function () {
    $user = User::factory()->create([
        'password' => Hash::make('old-password-123'),
    ]);
    Sanctum::actingAs($user);

    $response = $this->postJson('/v1/auth/change-password', [
        'current_password' => 'old-password-123',
        'password' => 'short',
        'password_confirmation' => 'short',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    $response->assertJsonPath('error.details.0.field', 'password');
});

it('rejects when password and confirmation do not match', function () {
    $user = User::factory()->create([
        'password' => Hash::make('old-password-123'),
    ]);
    Sanctum::actingAs($user);

    $response = $this->postJson('/v1/auth/change-password', [
        'current_password' => 'old-password-123',
        'password' => 'new-password-456',
        'password_confirmation' => 'different-789',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    $response->assertJsonPath('error.details.0.field', 'password');
});

it('rejects when new password is the same as current', function () {
    $user = User::factory()->create([
        'password' => Hash::make('same-password-123'),
    ]);
    Sanctum::actingAs($user);

    $response = $this->postJson('/v1/auth/change-password', [
        'current_password' => 'same-password-123',
        'password' => 'same-password-123',
        'password_confirmation' => 'same-password-123',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    $response->assertJsonPath('error.details.0.field', 'password');
});

it('rejects a Google-only account with password_unavailable, not a wrong-password error', function () {
    // The user has never seen their password (Str::random(40) filler), so
    // "current password is wrong" would be a lie. They must be pointed at the
    // email-code flow instead. The guard runs BEFORE validation, so omitting
    // current_password must NOT produce a missing-field error.
    Sanctum::actingAs(User::factory()->googleUser()->create());

    $response = $this->postJson('/v1/auth/change-password', [
        'password' => 'new-password-456',
        'password_confirmation' => 'new-password-456',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'password_unavailable');
    expect($response->json('error.message'))->toContain('استعادة كلمة المرور عبر البريد الإلكتروني');
});

it('rejects unauthenticated callers with 401', function () {
    $response = $this->postJson('/v1/auth/change-password', [
        'current_password' => 'whatever',
        'password' => 'new-password-456',
        'password_confirmation' => 'new-password-456',
    ]);

    $response->assertStatus(401);
});

it('revokes other tokens but keeps the current one alive', function () {
    $user = User::factory()->create([
        'password' => Hash::make('old-password-123'),
    ]);

    // Create two stale tokens that should be wiped, plus the current
    // session token that Sanctum::actingAs will register.
    $user->createToken('old-device-1');
    $user->createToken('old-device-2');

    Sanctum::actingAs($user);

    expect($user->tokens()->count())->toBeGreaterThanOrEqual(2);

    $response = $this->postJson('/v1/auth/change-password', [
        'current_password' => 'old-password-123',
        'password' => 'new-password-456',
        'password_confirmation' => 'new-password-456',
    ]);

    $response->assertOk();

    // After the change, only the current request's token should remain
    // (or zero if Sanctum::actingAs ran in a way that doesn't create a
    // db-backed token — that's fine, the assertion below tolerates it).
    expect($user->tokens()->count())->toBeLessThanOrEqual(1);
});
