<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/**
 * Registers a test-only route with the `idempotency` middleware. The handler
 * returns a random nonce so we can detect whether the middleware replayed a
 * cached response (same nonce) or re-executed the handler (different nonce).
 */
beforeEach(function () {
    Route::middleware(['api', 'idempotency'])
        ->post('/_test/idempotent-echo', function (Request $r) {
            return response()->json([
                'data' => [
                    'echo' => $r->input('echo'),
                    'nonce' => Str::random(16),
                ],
            ], 201);
        });

    Route::middleware(['api', 'idempotency'])
        ->get('/_test/idempotent-read', function () {
            return response()->json(['data' => ['ok' => true]]);
        });

    Route::middleware(['api', 'idempotency'])
        ->post('/_test/idempotent-other', function () {
            return response()->json(['data' => ['endpoint' => 'other']]);
        });

    Route::middleware(['api', 'idempotency:optional'])
        ->post('/_test/idempotent-optional', function () {
            return response()->json(['data' => ['ok' => true]]);
        });
});

it('executes and returns 201 on a first request with a key', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Idempotency-Key', 'key-first')
        ->postJson('/_test/idempotent-echo', ['echo' => 'hello']);

    $response->assertStatus(201);
    $response->assertJsonPath('data.echo', 'hello');
    expect($response->json('data.nonce'))->toBeString()->not->toBeEmpty();
});

it('replays the cached response bit-for-bit on same key + same body', function () {
    Sanctum::actingAs(User::factory()->create());

    $first = $this->withHeader('Idempotency-Key', 'key-replay')
        ->postJson('/_test/idempotent-echo', ['echo' => 'hello']);

    $second = $this->withHeader('Idempotency-Key', 'key-replay')
        ->postJson('/_test/idempotent-echo', ['echo' => 'hello']);

    $first->assertStatus(201);
    $second->assertStatus(201);

    // Handler must NOT be re-executed → same nonce in both responses.
    expect($first->json('data.nonce'))->toBe($second->json('data.nonce'));
});

it('returns 409 idempotency_conflict when same key is used with a different body', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->withHeader('Idempotency-Key', 'key-conflict')
        ->postJson('/_test/idempotent-echo', ['echo' => 'hello'])
        ->assertStatus(201);

    $response = $this->withHeader('Idempotency-Key', 'key-conflict')
        ->postJson('/_test/idempotent-echo', ['echo' => 'different']);

    $response->assertStatus(409);
    $response->assertJsonPath('error.code', 'idempotency_conflict');
});

it('returns 409 when the same key and body are reused on another endpoint', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->withHeader('Idempotency-Key', 'key-cross-endpoint')
        ->postJson('/_test/idempotent-echo')
        ->assertCreated();

    $this->withHeader('Idempotency-Key', 'key-cross-endpoint')
        ->postJson('/_test/idempotent-other')
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'idempotency_conflict');
});

it('requires an Idempotency-Key header on a protected write', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->postJson('/_test/idempotent-echo', ['echo' => 'hello']);

    $response->assertStatus(422);
    $response->assertJsonPath('error.code', 'validation_error');
    expect(collect($response->json('error.details'))->pluck('field'))
        ->toContain('Idempotency-Key');
});

it('passes GET requests through without requiring a key', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/_test/idempotent-read')
        ->assertOk()
        ->assertJsonPath('data.ok', true);
});

it('allows a protected transition without a key when compatibility mode is optional', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/_test/idempotent-optional')
        ->assertOk()
        ->assertJsonPath('data.ok', true);
});

it('executes again after an idempotency record expires', function () {
    Sanctum::actingAs(User::factory()->create());

    $first = $this->withHeader('Idempotency-Key', 'key-expired')
        ->postJson('/_test/idempotent-echo', ['echo' => 'hello'])
        ->assertCreated();

    $this->travel(25)->hours();

    $second = $this->withHeader('Idempotency-Key', 'key-expired')
        ->postJson('/_test/idempotent-echo', ['echo' => 'hello'])
        ->assertCreated();

    expect($second->json('data.nonce'))->not->toBe($first->json('data.nonce'));
});

it('scopes the cache by user — different users with the same key do not collide', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    Sanctum::actingAs($alice);
    $aliceResponse = $this->withHeader('Idempotency-Key', 'shared-key')
        ->postJson('/_test/idempotent-echo', ['echo' => 'alice-was-here']);

    Sanctum::actingAs($bob);
    $bobResponse = $this->withHeader('Idempotency-Key', 'shared-key')
        ->postJson('/_test/idempotent-echo', ['echo' => 'bob-was-here']);

    $aliceResponse->assertStatus(201);
    $bobResponse->assertStatus(201);

    // Each user got their own handler execution — Bob was NOT served Alice's cached response.
    expect($aliceResponse->json('data.echo'))->toBe('alice-was-here');
    expect($bobResponse->json('data.echo'))->toBe('bob-was-here');
    expect($aliceResponse->json('data.nonce'))->not->toBe($bobResponse->json('data.nonce'));
});
