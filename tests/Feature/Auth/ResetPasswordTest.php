<?php

declare(strict_types=1);

use App\Models\PasswordResetCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * @param  array<string, mixed>  $overrides
 */
function makeResetCode(string $email, string $code = '123456', array $overrides = []): PasswordResetCode
{
    return PasswordResetCode::create(array_merge([
        'email' => $email,
        'code_hash' => Hash::make($code),
        'expires_at' => now()->addMinutes(15),
        'attempts' => 0,
    ], $overrides));
}

it('resets the password with a valid code, burns the code, and revokes sessions', function () {
    $user = User::factory()->create([
        'email' => 'u@demo.test',
        'password' => Hash::make('old-password-1'),
    ]);
    $user->createToken('device');
    $reset = makeResetCode('u@demo.test', '123456');

    $this->postJson('/v1/auth/reset-password', [
        'email' => 'u@demo.test',
        'code' => '123456',
        'password' => 'new-password-2',
        'password_confirmation' => 'new-password-2',
    ])->assertOk()
        ->assertJsonPath('data.message', 'Your password has been updated. You can sign in now.');

    $user->refresh();
    expect(Hash::check('new-password-2', (string) $user->password))->toBeTrue();
    expect($reset->fresh()->used_at)->not->toBeNull(); // code burned
    expect($user->tokens()->count())->toBe(0);         // all sessions revoked
});

it('gives a Google-only user a usable password without unlinking Google', function () {
    // This is the escape hatch for social-only accounts: they cannot use
    // change-password, so the email-code flow is how they get a real password.
    // Afterwards the account must stop reporting itself as social-only —
    // otherwise it would be permanently locked out of change-password.
    $user = User::factory()->googleUser()->create(['email' => 'g@demo.test']);
    $googleId = $user->google_id;
    makeResetCode('g@demo.test', '123456');

    expect($user->hasUsablePassword())->toBeFalse();

    $this->postJson('/v1/auth/reset-password', [
        'email' => 'g@demo.test',
        'code' => '123456',
        'password' => 'chosen-password-9',
        'password_confirmation' => 'chosen-password-9',
    ])->assertOk();

    $user->refresh();
    expect(Hash::check('chosen-password-9', (string) $user->password))->toBeTrue()
        ->and($user->auth_provider)->toBe('email')
        ->and($user->hasUsablePassword())->toBeTrue()
        // Setting a password adds a second way in — it must not unlink Google.
        ->and($user->google_id)->toBe($googleId);
});

// Anti-enumeration: a missing/expired code must be INDISTINGUISHABLE from a
// wrong code. forgot-password is unauthenticated, so a distinct "no active
// code" response would let an attacker probe whether any email has a live
// reset code. Both paths now return 422 otp_invalid with the same message.
it('returns 422 otp_invalid (not a distinct not-found) when there is no active code', function () {
    User::factory()->create(['email' => 'u@demo.test']);

    $this->postJson('/v1/auth/reset-password', [
        'email' => 'u@demo.test',
        'code' => '123456',
        'password' => 'new-password-2',
        'password_confirmation' => 'new-password-2',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'otp_invalid');
});

it('returns 422 otp_invalid when the code has expired', function () {
    User::factory()->create(['email' => 'u@demo.test']);
    makeResetCode('u@demo.test', '123456', ['expires_at' => now()->subMinute()]);

    $this->postJson('/v1/auth/reset-password', [
        'email' => 'u@demo.test',
        'code' => '123456',
        'password' => 'new-password-2',
        'password_confirmation' => 'new-password-2',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'otp_invalid');
});

it('returns an identical response for no-code and wrong-code (no enumeration oracle)', function () {
    // Email A has NO active code; email B has a code but we send the wrong one.
    User::factory()->create(['email' => 'no-code@demo.test']);
    User::factory()->create(['email' => 'has-code@demo.test']);
    makeResetCode('has-code@demo.test', '123456');

    $noCode = $this->postJson('/v1/auth/reset-password', [
        'email' => 'no-code@demo.test',
        'code' => '000000',
        'password' => 'new-password-2',
        'password_confirmation' => 'new-password-2',
    ]);

    $wrongCode = $this->postJson('/v1/auth/reset-password', [
        'email' => 'has-code@demo.test',
        'code' => '000000',
        'password' => 'new-password-2',
        'password_confirmation' => 'new-password-2',
    ]);

    expect($noCode->status())->toBe($wrongCode->status());
    expect($noCode->json('error.code'))->toBe($wrongCode->json('error.code'));
    expect($noCode->json('error.message'))->toBe($wrongCode->json('error.message'));
});

it('returns 422 otp_invalid and increments attempts on a wrong code', function () {
    User::factory()->create([
        'email' => 'u@demo.test',
        'password' => Hash::make('old-password-1'),
    ]);
    $reset = makeResetCode('u@demo.test', '123456');

    $this->postJson('/v1/auth/reset-password', [
        'email' => 'u@demo.test',
        'code' => '000000',
        'password' => 'new-password-2',
        'password_confirmation' => 'new-password-2',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'otp_invalid');

    expect($reset->fresh()->attempts)->toBe(1);
});

it('returns 422 otp_too_many_attempts (NOT 429) once the cap is hit, and burns the code', function () {
    // Unifies with the OTP verify flow (OtpController uses 422 for the same
    // code). 429 is reserved for real rate-limiting (rate_limited).
    User::factory()->create(['email' => 'u@demo.test']);
    $reset = makeResetCode('u@demo.test', '123456', ['attempts' => 5]);

    $this->postJson('/v1/auth/reset-password', [
        'email' => 'u@demo.test',
        'code' => '123456',
        'password' => 'new-password-2',
        'password_confirmation' => 'new-password-2',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'otp_too_many_attempts');

    expect($reset->fresh()->used_at)->not->toBeNull(); // code burned
});

it('rejects an invalid payload with 422 validation_error', function () {
    $this->postJson('/v1/auth/reset-password', [
        'email' => 'not-an-email',
        'code' => '12',
        'password' => 'short',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');
});
