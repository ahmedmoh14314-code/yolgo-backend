<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Http;

it('creates a user and returns a token on valid registration', function () {
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'أحمد',
        'last_name' => 'الخطيب',
        'email' => 'ahmad@example.com',
        'phone' => '+963912345678',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated();
    $response->assertJsonStructure([
        'data' => [
            'token',
            'user' => ['id', 'first_name', 'last_name', 'email', 'phone', 'account_type', 'email_verified', 'phone_verified', 'driver_onboarding_step', 'created_at'],
        ],
    ]);
    $response->assertJsonPath('data.user.email', 'ahmad@example.com');
    $response->assertJsonPath('data.user.phone', '+963912345678');
    $response->assertJsonPath('data.user.account_type', 'rider');
    $response->assertJsonPath('data.user.email_verified', false);
    $response->assertJsonPath('data.user.phone_verified', false);
    $response->assertJsonPath('data.user.driver_onboarding_step', null);

    expect(User::where('email', 'ahmad@example.com')->exists())->toBeTrue();
});

it('does not return the password hash in the response', function () {
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'علي',
        'last_name' => 'حسن',
        'email' => 'ali@example.com',
        'phone' => '+963911111111',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated();
    expect($response->json('data.user.password'))->toBeNull();
    expect($response->getContent())->not->toContain('password123');
});

it('rejects a duplicate email', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'taken@example.com',
        'phone' => '+963922222222',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('email');
});

it('rejects a duplicate phone', function () {
    User::factory()->create(['phone' => '+963933333333']);

    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'new@example.com',
        'phone' => '+963933333333',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('phone');
});

it('rejects a malformed international phone', function () {
    // After the move to international E.164 (+[country][subscriber], 8–15
    // digits) the old "non-Syrian = rejected" invariant no longer holds.
    // Valid formats like +14155552671 now pass. This still rejects
    // obviously malformed inputs: missing +, leading 0 after +, too short.
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'intl@example.com',
        'phone' => '963912345678', // missing + prefix
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('phone');
});

it('rejects mismatched password confirmation', function () {
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'mismatch@example.com',
        'phone' => '+963944444444',
        'password' => 'password123',
        'password_confirmation' => 'different123',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
});

it('rejects a short password', function () {
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'short@example.com',
        'phone' => '+963955555555',
        'password' => 'short',
        'password_confirmation' => 'short',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
});

it('rejects mass assignment of verification fields via the request body', function () {
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'Sneaky',
        'last_name' => 'Hacker',
        'email' => 'sneaky@example.com',
        'phone' => '+963966666666',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'email_verified_at' => now()->toIso8601String(),
        'phone_verified_at' => now()->toIso8601String(),
    ]);

    $response->assertCreated();
    $user = User::where('email', 'sneaky@example.com')->firstOrFail();
    expect($user->email_verified_at)->toBeNull();
    expect($user->phone_verified_at)->toBeNull();
});

it('registration does not depend on WhatsApp/n8n — no outbound HTTP is made', function () {
    // Registration must never reach out to the OTP/WhatsApp provider. Faking
    // the HTTP client and asserting nothing was sent proves the flow has no
    // dependency on n8n/Meta being configured.
    Http::fake();

    $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'بلا',
        'last_name' => 'اتصال',
        'email' => 'noout@example.com',
        'phone' => '+963988888888',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertCreated();

    Http::assertNothingSent();
});

it('the returned token works immediately on /v1/auth/me', function () {
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'Fresh',
        'last_name' => 'User',
        'email' => 'fresh@example.com',
        'phone' => '+963977777777',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $token = $response->json('data.token');
    expect($token)->toBeString()->not->toBeEmpty();

    $me = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/v1/auth/me');
    $me->assertOk();
    $me->assertJsonPath('data.email', 'fresh@example.com');
});
