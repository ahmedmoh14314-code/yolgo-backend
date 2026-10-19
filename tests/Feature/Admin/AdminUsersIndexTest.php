<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\User;

/** Issue an admin token carrying the `admin` ability. */
function adminUsersListToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated request', function () {
    $this->getJson('/v1/admin/users')->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/users')->assertForbidden();
});

it('rejects a mobile User token', function () {
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/users')->assertUnauthorized();
});

it('allows a moderator', function () {
    $this->withToken(adminUsersListToken())->getJson('/v1/admin/users')->assertOk();
});

it('allows a super_admin', function () {
    $this->withToken(adminUsersListToken(AdminUser::factory()->superAdmin()->create()))
        ->getJson('/v1/admin/users')->assertOk();
});

// --- pagination + light row shape -----------------------------------------

it('paginates 15 per page with stable meta and a light row shape', function () {
    User::factory()->count(20)->create();

    $res = $this->withToken(adminUsersListToken())->getJson('/v1/admin/users')->assertOk();

    $res->assertJsonStructure([
        'data' => [[
            'id', 'full_name', 'email', 'phone', 'account_type',
            'email_verified', 'phone_verified', 'profile_photo_url',
            'created_at', 'trips_count', 'bookings_count',
        ]],
        'meta' => ['current_page', 'last_page', 'per_page', 'total'],
    ]);
    expect($res->json('meta.per_page'))->toBe(15)
        ->and($res->json('meta.total'))->toBe(20)
        ->and($res->json('data'))->toHaveCount(15);

    $this->withToken(adminUsersListToken())->getJson('/v1/admin/users?page=2')
        ->assertOk()->assertJsonCount(5, 'data');
});

it('keeps the list light — no eligibility/vehicle/ratings on a row', function () {
    User::factory()->driver()->create();
    $res = $this->withToken(adminUsersListToken())->getJson('/v1/admin/users')->assertOk();

    expect($res->json('data.0'))
        ->not->toHaveKey('can_publish')
        ->not->toHaveKey('vehicle_summary')
        ->not->toHaveKey('rating_received')
        ->not->toHaveKey('password');
});

// --- search ----------------------------------------------------------------

it('searches by name, email and phone (case-insensitive)', function () {
    $zaid = User::factory()->create([
        'first_name' => 'Zaid', 'last_name' => 'Hello',
        'email' => 'zaid@example.com', 'phone' => '+963900111222',
    ]);
    User::factory()->create([
        'first_name' => 'Omar', 'email' => 'omar@example.com', 'phone' => '+963900999888',
    ]);

    foreach (['ZAID', 'zaid@example', '900111'] as $q) {
        $res = $this->withToken(adminUsersListToken())->getJson('/v1/admin/users?q='.$q)->assertOk();
        expect($res->json('data'))->toHaveCount(1)
            ->and($res->json('data.0.id'))->toBe($zaid->id);
    }
});

it('escapes % so a wildcard search does not match everyone', function () {
    User::factory()->count(3)->create(); // none contain a literal %

    // %25 decodes to a literal '%'. Escaped, it matches only literal-% strings.
    $res = $this->withToken(adminUsersListToken())->getJson('/v1/admin/users?q=%25')->assertOk();
    expect($res->json('data'))->toHaveCount(0);
});

// --- filters ---------------------------------------------------------------

it('filters by account_type', function () {
    User::factory()->count(2)->create();           // riders
    User::factory()->driver()->count(3)->create(); // drivers

    $res = $this->withToken(adminUsersListToken())->getJson('/v1/admin/users?account_type=driver')->assertOk();
    expect($res->json('meta.total'))->toBe(3)
        ->and(collect($res->json('data'))->pluck('account_type')->unique()->all())->toBe(['driver']);
});

it('filters by email_verified true and false', function () {
    User::factory()->count(2)->create();                  // verified (factory default)
    User::factory()->emailUnverified()->count(3)->create();

    $verified = $this->withToken(adminUsersListToken())->getJson('/v1/admin/users?email_verified=1')->assertOk();
    $unverified = $this->withToken(adminUsersListToken())->getJson('/v1/admin/users?email_verified=0')->assertOk();

    expect($verified->json('meta.total'))->toBe(2)
        ->and($unverified->json('meta.total'))->toBe(3);
});

it('filters by created date range', function () {
    $old = User::factory()->create(['created_at' => now()->subDays(10)]);
    $new = User::factory()->create();

    $cutoff = now()->subDays(5)->toDateString();

    $from = $this->withToken(adminUsersListToken())->getJson('/v1/admin/users?created_from='.$cutoff)->assertOk();
    expect(collect($from->json('data'))->pluck('id')->all())->toContain($new->id)->not->toContain($old->id);

    $to = $this->withToken(adminUsersListToken())->getJson('/v1/admin/users?created_to='.$cutoff)->assertOk();
    expect(collect($to->json('data'))->pluck('id')->all())->toContain($old->id)->not->toContain($new->id);
});

// --- validation ------------------------------------------------------------

it('returns 422 for bad filters', function () {
    $token = adminUsersListToken();
    $this->withToken($token)->getJson('/v1/admin/users?account_type=wizard')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/users?email_verified=maybe')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/users?created_from=2026-01-10&created_to=2026-01-01')->assertStatus(422);
});

it('returns 422 for a non-whitelisted sort', function () {
    $token = adminUsersListToken();
    $this->withToken($token)->getJson('/v1/admin/users?sort=full_name')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/users?sort=password')->assertStatus(422);
});

it('accepts a whitelisted sort', function () {
    User::factory()->count(2)->create();
    $token = adminUsersListToken();
    $this->withToken($token)->getJson('/v1/admin/users?sort=created_at')->assertOk();
    $this->withToken($token)->getJson('/v1/admin/users?sort=-id')->assertOk();
});

// --- PII + empty -----------------------------------------------------------

it('intentionally exposes email and phone in the list', function () {
    User::factory()->create(['email' => 'visible@example.com', 'phone' => '+963900000001']);

    $res = $this->withToken(adminUsersListToken())->getJson('/v1/admin/users')->assertOk();
    expect($res->json('data.0.email'))->toBe('visible@example.com')
        ->and($res->json('data.0.phone'))->toBe('+963900000001');
});

it('returns an empty data array when nothing matches', function () {
    User::factory()->driver()->count(2)->create();

    $res = $this->withToken(adminUsersListToken())->getJson('/v1/admin/users?q=nonexistentxyz')->assertOk();
    expect($res->json('data'))->toHaveCount(0)
        ->and($res->json('meta.total'))->toBe(0);
});
