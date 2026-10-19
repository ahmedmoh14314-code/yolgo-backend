<?php

declare(strict_types=1);

use App\Exceptions\CannotBookWithActiveTripException;
use App\Exceptions\DriverNotEligibleException;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InvalidGoogleTokenException;
use App\Exceptions\StateConflictException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

/*
|--------------------------------------------------------------------------
| Error envelope — central exception mapping  (audit: testing-4)
|--------------------------------------------------------------------------
|
| The single source of truth for the error envelope is the withExceptions()
| closure in bootstrap/app.php + App\Support\ApiResponse\ErrorEnvelope. Every
| typed exception the services throw maps to a stable {code, http status}.
| Previously only not_found + internal_error were pinned; this file pins one
| case per mapped code so a change to the mapping can never ship silently.
|
| Each case throws the exception from a throwaway route and asserts the
| rendered envelope — it tests the MAPPING in isolation, independent of any
| business-logic path that happens to raise the exception.
*/

/**
 * Register a throwaway /v1 route that throws, hit it, return the response.
 * Mirrors the existing internal_error probe below. A fresh app boots per
 * test, so re-registering the same path across tests is safe.
 */
function probeEnvelope(Closure $throw): TestResponse
{
    Route::get('/v1/_envelope_probe', $throw);

    return test()->getJson('/v1/_envelope_probe');
}

it('returns a not_found envelope for an unknown route', function () {
    $response = $this->getJson('/v1/this-route-does-not-exist');

    $response->assertStatus(404);
    $response->assertJsonPath('error.code', 'not_found');
    $response->assertJsonStructure(['error' => ['code', 'message']]);
});

it('returns a clean internal_error envelope with no leaked detail when debug is off', function () {
    // Register a temporary route that always throws.
    config(['app.debug' => false]);

    Route::get('/v1/_boom', function () {
        throw new RuntimeException('SECRET_STACK_DETAIL_xyz123');
    });

    $response = $this->getJson('/v1/_boom');

    $response->assertStatus(500);
    $response->assertJsonPath('error.code', 'internal_error');

    $body = $response->getContent();
    expect($body)->not->toContain('SECRET_STACK_DETAIL_xyz123');
    expect($body)->not->toContain('RuntimeException');
    expect($body)->not->toContain('bootstrap/app.php');
});

// ──────────────────────────────────────────────────────────────────
// One case per mapped code
// ──────────────────────────────────────────────────────────────────

it('maps ValidationException to 422 validation_error with a details[] of {field, code, message}', function () {
    $response = probeEnvelope(fn () => throw ValidationException::withMessages([
        'phone' => ['رقم الهاتف غير صالح.'],
    ]));

    $response->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_error')
        ->assertJsonStructure(['error' => ['code', 'message', 'details' => [['field', 'code', 'message']]]]);
    expect(collect($response->json('error.details'))->pluck('field'))->toContain('phone');
});

it('maps AuthenticationException to 401 unauthenticated', function () {
    probeEnvelope(fn () => throw new AuthenticationException)
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated')
        ->assertJsonStructure(['error' => ['code', 'message']]);
});

it('maps AuthorizationException to 403 forbidden', function () {
    probeEnvelope(fn () => throw new AuthorizationException)
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
});

it('maps ModelNotFoundException (findOrFail) to 404 not_found', function () {
    // The framework converts ModelNotFoundException -> NotFoundHttpException
    // before the render callbacks run, so the not_found mapping catches it.
    probeEnvelope(fn () => throw new ModelNotFoundException)
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('maps ThrottleRequestsException to 429 rate_limited', function () {
    probeEnvelope(fn () => throw new ThrottleRequestsException('Too Many Attempts.'))
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited');
});

it('maps StateConflictException to 409 state_conflict and passes its message through', function () {
    probeEnvelope(fn () => throw new StateConflictException('لا يمكن تنفيذ هذه العملية الآن.'))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'state_conflict')
        ->assertJsonPath('error.message', 'لا يمكن تنفيذ هذه العملية الآن.');
});

it('maps IdempotencyConflictException to 409 idempotency_conflict (distinct from state_conflict)', function () {
    probeEnvelope(fn () => throw new IdempotencyConflictException)
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'idempotency_conflict');
});

it('maps CannotBookWithActiveTripException to 409 cannot_book_with_active_trip', function () {
    probeEnvelope(fn () => throw new CannotBookWithActiveTripException)
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'cannot_book_with_active_trip');
});

it('maps InvalidGoogleTokenException to 401 invalid_google_token and leaks no token detail', function () {
    $response = probeEnvelope(
        fn () => throw new InvalidGoogleTokenException('signature check failed for aud=leaky-client-id'),
    );

    $response->assertStatus(401)
        ->assertJsonPath('error.code', 'invalid_google_token');
    expect($response->getContent())->not->toContain('leaky-client-id');
});

it('maps DriverNotEligibleException to 403 driver_not_eligible and surfaces blocker codes in details[]', function () {
    $response = probeEnvelope(
        fn () => throw new DriverNotEligibleException(blockers: ['photo_missing', 'phone_unverified']),
    );

    $response->assertStatus(403)
        ->assertJsonPath('error.code', 'driver_not_eligible');
    expect(collect($response->json('error.details'))->pluck('code'))
        ->toContain('photo_missing')
        ->toContain('phone_unverified');
});
