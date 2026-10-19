<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * Build the signed URL the real VerifyEmail notification would generate.
 */
function signedVerifyUrl(User $user, ?int $expireMinutes = null): string
{
    return URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes($expireMinutes ?? 60),
        [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ],
    );
}

it('marks the user as verified on a valid signed URL', function () {
    $user = User::factory()->emailUnverified()->create();

    $response = $this->get(signedVerifyUrl($user));

    $response->assertOk();
    $response->assertHeader('Content-Type', 'text/html; charset=UTF-8');
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('returns an HTML landing page (not JSON)', function () {
    $user = User::factory()->emailUnverified()->create();

    $response = $this->get(signedVerifyUrl($user));

    $response->assertOk();
    expect($response->getContent())->toContain('<!doctype html>');
    expect($response->headers->get('Content-Type'))->toContain('text/html');
});

it('rejects a tampered signature with an HTML error page', function () {
    $user = User::factory()->emailUnverified()->create();

    $url = signedVerifyUrl($user);
    $tampered = $url.'&extra=evil';

    $response = $this->get($tampered);

    $response->assertStatus(403);
    expect($response->headers->get('Content-Type'))->toContain('text/html');
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('rejects an expired signed URL', function () {
    $user = User::factory()->emailUnverified()->create();

    // Build a URL that expired an hour ago.
    $url = URL::temporarySignedRoute(
        'verification.verify',
        now()->subHour(),
        [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ],
    );

    $response = $this->get($url);

    $response->assertStatus(403);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('rejects a URL with a wrong hash (no user enumeration)', function () {
    $user = User::factory()->emailUnverified()->create();

    $url = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        [
            'id' => $user->getKey(),
            'hash' => sha1('some-other-email@example.com'),
        ],
    );

    $response = $this->get($url);

    $response->assertStatus(403);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('rejects a URL for a non-existent user id', function () {
    // Build a signature for a user id that doesn't exist.
    $url = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        [
            'id' => 999999,
            'hash' => sha1('anything@example.com'),
        ],
    );

    $response = $this->get($url);

    $response->assertStatus(403);
});

it('is idempotent for an already-verified user', function () {
    $user = User::factory()->create(); // already verified

    $response = $this->get(signedVerifyUrl($user));

    $response->assertOk();
    expect($response->getContent())->toContain('<!doctype html>');
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});
