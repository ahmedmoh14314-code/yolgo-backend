<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Auth\GoogleTokenVerifier;
use App\Services\Auth\VerifiedGoogleUser;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\Support\FakeGoogleTokenVerifier;

// Disable the auth throttle so this file can make many /auth/google calls in
// one run without tripping the 10/min limiter.
beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
});

/**
 * Bind the fake verifier so POST /v1/auth/google sees `$payload` (or a
 * verification failure when null). Must be called before the request.
 */
function fakeGoogle(?VerifiedGoogleUser $payload): void
{
    app()->instance(GoogleTokenVerifier::class, new FakeGoogleTokenVerifier($payload));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function googleClaims(array $overrides = []): VerifiedGoogleUser
{
    // array_key_exists (not ??) so an explicit null override is honored
    // rather than falling back to the default.
    return new VerifiedGoogleUser(
        sub: $overrides['sub'] ?? 'google-sub-123',
        email: array_key_exists('email', $overrides) ? $overrides['email'] : 'sara@gmail.com',
        emailVerified: $overrides['emailVerified'] ?? true,
        name: array_key_exists('name', $overrides) ? $overrides['name'] : 'Sara Hassan',
        givenName: array_key_exists('givenName', $overrides) ? $overrides['givenName'] : 'Sara',
        familyName: array_key_exists('familyName', $overrides) ? $overrides['familyName'] : 'Hassan',
    );
}

// ──────────────────────────────────────────────────
// New rider creation
// ──────────────────────────────────────────────────

it('creates a new rider user from a valid Google token', function () {
    fakeGoogle(googleClaims());

    $response = $this->postJson('/v1/auth/google', ['id_token' => 'valid-token']);

    $response->assertOk();
    $response->assertJsonStructure([
        'data' => ['token', 'user' => ['id', 'email', 'account_type', 'email_verified', 'driver_onboarding_step']],
    ]);
    $response->assertJsonPath('data.user.account_type', 'rider');
    $response->assertJsonPath('data.user.email', 'sara@gmail.com');
    $response->assertJsonPath('data.user.email_verified', true);
    // Rider → no driver onboarding kicked off.
    $response->assertJsonPath('data.user.driver_onboarding_step', null);
    expect($response->json('data.token'))->toBeString()->not->toBeEmpty();

    $user = User::where('email', 'sara@gmail.com')->firstOrFail();
    expect($user->account_type)->toBe('rider');
    expect($user->phone)->toBeNull();
    expect($user->google_id)->toBe('google-sub-123');
    expect($user->auth_provider)->toBe('google');
    expect($user->email_verified_at)->not->toBeNull();
    expect(User::count())->toBe(1);
});

it('derives first/last name from the Google name claim', function () {
    fakeGoogle(googleClaims(['givenName' => null, 'familyName' => null, 'name' => 'محمد الأحمد']));

    $this->postJson('/v1/auth/google', ['id_token' => 'x'])->assertOk();

    $user = User::firstOrFail();
    expect($user->first_name)->toBe('محمد');
    expect($user->last_name)->toBe('الأحمد');
});

// ──────────────────────────────────────────────────
// Existing user: by google_id, then by verified email
// ──────────────────────────────────────────────────

it('logs in an existing user matched by google_id without creating a duplicate', function () {
    $existing = User::factory()->driver()->googleUser()->create([
        'email' => 'driver@gmail.com',
        'google_id' => 'sub-driver',
    ]);

    fakeGoogle(googleClaims(['sub' => 'sub-driver', 'email' => 'driver@gmail.com']));

    $response = $this->postJson('/v1/auth/google', ['id_token' => 'x']);

    $response->assertOk();
    $response->assertJsonPath('data.user.id', $existing->id);
    // account_type preserved — Google login never demotes a driver.
    $response->assertJsonPath('data.user.account_type', 'driver');
    expect(User::count())->toBe(1);
});

it('links Google to an existing user matched by verified email, preserving their data', function () {
    $existing = User::factory()->driver()->create([
        'email' => 'link@gmail.com',
        'phone' => '+963911112222',
    ]);
    expect($existing->google_id)->toBeNull();

    fakeGoogle(googleClaims(['sub' => 'sub-link', 'email' => 'link@gmail.com']));

    $response = $this->postJson('/v1/auth/google', ['id_token' => 'x']);

    $response->assertOk();
    $response->assertJsonPath('data.user.id', $existing->id);
    $response->assertJsonPath('data.user.account_type', 'driver');

    $existing->refresh();
    expect($existing->google_id)->toBe('sub-link');     // linked
    expect($existing->account_type)->toBe('driver');    // preserved
    expect($existing->phone)->toBe('+963911112222');    // preserved
    expect(User::count())->toBe(1);                       // no duplicate
});

it('does not create duplicate users on repeated Google sign-in', function () {
    fakeGoogle(googleClaims());
    $this->postJson('/v1/auth/google', ['id_token' => 'x'])->assertOk();

    fakeGoogle(googleClaims()); // same sub + email
    $this->postJson('/v1/auth/google', ['id_token' => 'y'])->assertOk();

    expect(User::count())->toBe(1);
});

// ──────────────────────────────────────────────────
// Rejections
// ──────────────────────────────────────────────────

it('rejects a Google token whose email is not verified', function () {
    fakeGoogle(googleClaims(['emailVerified' => false]));

    $this->postJson('/v1/auth/google', ['id_token' => 'x'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'invalid_google_token');

    expect(User::count())->toBe(0);
});

it('rejects a Google token with no email', function () {
    fakeGoogle(googleClaims(['email' => null]));

    $this->postJson('/v1/auth/google', ['id_token' => 'x'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'invalid_google_token');

    expect(User::count())->toBe(0);
});

it('rejects an invalid / unverifiable Google token', function () {
    fakeGoogle(null); // verifier could not validate signature/expiry

    $this->postJson('/v1/auth/google', ['id_token' => 'tampered'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'invalid_google_token');

    expect(User::count())->toBe(0);
});

it('rejects a token for the wrong audience', function () {
    // Audience enforcement lives in the real verifier (GoogleIdTokenVerifier),
    // which returns null on an audience mismatch; the fake simulates that
    // verification failure. The service must then reject with 401.
    fakeGoogle(null);

    $this->postJson('/v1/auth/google', ['id_token' => 'wrong-aud'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'invalid_google_token');

    expect(User::count())->toBe(0);
});

it('returns 422 when id_token is missing', function () {
    $this->postJson('/v1/auth/google', [])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error');
});

// ──────────────────────────────────────────────────
// Interplay with password auth (must stay intact)
// ──────────────────────────────────────────────────

it('a Google-created user cannot log in with a password', function () {
    fakeGoogle(googleClaims());
    $this->postJson('/v1/auth/google', ['id_token' => 'x'])->assertOk();

    // The user never set a password (random hash stored) — any guess fails.
    $this->postJson('/v1/auth/login', ['email' => 'sara@gmail.com', 'password' => 'password'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('password registration still requires a phone (Google does not)', function () {
    $response = $this->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'بدون',
        'last_name' => 'هاتف',
        'email' => 'nophone@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('phone');
});

it('a null-phone Google user and a normal phone user coexist', function () {
    User::factory()->create(['phone' => '+963911110000']); // normal password user

    fakeGoogle(googleClaims());
    $this->postJson('/v1/auth/google', ['id_token' => 'x'])->assertOk();

    expect(User::count())->toBe(2);
    expect(User::whereNull('phone')->count())->toBe(1);
});
