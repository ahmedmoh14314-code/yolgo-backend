<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;

/** Issue an admin token carrying the `admin` ability. */
function adminTripsListToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated request', function () {
    $this->getJson('/v1/admin/trips')->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/trips')->assertForbidden();
});

it('rejects a mobile User token', function () {
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/trips')->assertUnauthorized();
});

it('allows a moderator', function () {
    $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips')->assertOk();
});

it('allows a super_admin', function () {
    $this->withToken(adminTripsListToken(AdminUser::factory()->superAdmin()->create()))
        ->getJson('/v1/admin/trips')->assertOk();
});

// --- pagination + rich row shape -------------------------------------------

it('paginates 15 per page with stable meta and a rich trip row shape', function () {
    Trip::factory()->count(20)->create();

    $res = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips')->assertOk();

    $res->assertJsonStructure([
        'data' => [[
            'id', 'status', 'origin_city', 'origin_area', 'destination_city', 'destination_area',
            'departure_at', 'created_at', 'price', 'currency', 'is_women_only',
            'seats' => ['available', 'accepted', 'total'],
            'requests_count', 'accepted_requests_count',
            'driver' => ['id', 'full_name', 'phone', 'account_type'],
            'vehicle',
        ]],
        'meta' => ['current_page', 'last_page', 'per_page', 'total'],
    ]);
    expect($res->json('meta.per_page'))->toBe(15)
        ->and($res->json('meta.total'))->toBe(20)
        ->and($res->json('data'))->toHaveCount(15);

    $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?page=2')
        ->assertOk()->assertJsonCount(5, 'data');
});

// --- filters ---------------------------------------------------------------

it('filters by status', function () {
    $published = Trip::factory()->create(['status' => Trip::STATUS_PUBLISHED]);
    $cancelled = Trip::factory()->create(['status' => Trip::STATUS_CANCELLED]);

    $res = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?status=cancelled')->assertOk();
    expect(collect($res->json('data'))->pluck('id')->all())
        ->toContain($cancelled->id)->not->toContain($published->id);
});

it('filters by driver_id', function () {
    $a = User::factory()->driver()->create();
    $b = User::factory()->driver()->create();
    $tripA = Trip::factory()->create(['driver_id' => $a->id]);
    $tripB = Trip::factory()->create(['driver_id' => $b->id]);

    $res = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?driver_id='.$a->id)->assertOk();
    expect(collect($res->json('data'))->pluck('id')->all())
        ->toContain($tripA->id)->not->toContain($tripB->id);
});

it('filters by origin_city and destination_city', function () {
    $match = Trip::factory()->create(['origin_city' => 'دمشق', 'destination_city' => 'حلب']);
    $other = Trip::factory()->create(['origin_city' => 'حمص', 'destination_city' => 'اللاذقية']);

    $byOrigin = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?origin_city=دمشق')->assertOk();
    expect(collect($byOrigin->json('data'))->pluck('id')->all())
        ->toContain($match->id)->not->toContain($other->id);

    $byDest = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?destination_city=حلب')->assertOk();
    expect(collect($byDest->json('data'))->pluck('id')->all())
        ->toContain($match->id)->not->toContain($other->id);
});

it('filters by is_women_only', function () {
    $women = Trip::factory()->create(['is_women_only' => true]);
    $mixed = Trip::factory()->create(['is_women_only' => false]);

    $on = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?is_women_only=1')->assertOk();
    expect(collect($on->json('data'))->pluck('id')->all())
        ->toContain($women->id)->not->toContain($mixed->id);

    $off = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?is_women_only=0')->assertOk();
    expect(collect($off->json('data'))->pluck('id')->all())
        ->toContain($mixed->id)->not->toContain($women->id);
});

it('filters by departure date range', function () {
    $soon = Trip::factory()->create(['departure_at' => now()->addDays(2)]);
    $later = Trip::factory()->create(['departure_at' => now()->addDays(10)]);

    $cutoff = now()->addDays(5)->toDateString();

    $from = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?departure_from='.$cutoff)->assertOk();
    expect(collect($from->json('data'))->pluck('id')->all())->toContain($later->id)->not->toContain($soon->id);

    $to = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?departure_to='.$cutoff)->assertOk();
    expect(collect($to->json('data'))->pluck('id')->all())->toContain($soon->id)->not->toContain($later->id);
});

it('filters by created date range', function () {
    $old = Trip::factory()->create(['created_at' => now()->subDays(10)]);
    $new = Trip::factory()->create();

    $cutoff = now()->subDays(5)->toDateString();

    $from = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?created_from='.$cutoff)->assertOk();
    expect(collect($from->json('data'))->pluck('id')->all())->toContain($new->id)->not->toContain($old->id);

    $to = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?created_to='.$cutoff)->assertOk();
    expect(collect($to->json('data'))->pluck('id')->all())->toContain($old->id)->not->toContain($new->id);
});

// --- validation ------------------------------------------------------------

it('returns 422 for a bad status', function () {
    $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?status=bogus')->assertStatus(422);
});

it('returns 422 for a bad boolean', function () {
    $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?is_women_only=maybe')->assertStatus(422);
});

it('returns 422 for a reversed date range', function () {
    $token = adminTripsListToken();
    $this->withToken($token)->getJson('/v1/admin/trips?departure_from=2026-02-10&departure_to=2026-02-01')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/trips?created_from=2026-02-10&created_to=2026-02-01')->assertStatus(422);
});

it('returns 422 for a non-whitelisted sort (no aggregate sorting)', function () {
    $token = adminTripsListToken();
    $this->withToken($token)->getJson('/v1/admin/trips?sort=price')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/trips?sort=accepted_seats_count')->assertStatus(422);
});

it('accepts a whitelisted sort', function () {
    Trip::factory()->count(2)->create();
    $token = adminTripsListToken();
    $this->withToken($token)->getJson('/v1/admin/trips?sort=departure_at')->assertOk();
    $this->withToken($token)->getJson('/v1/admin/trips?sort=-id')->assertOk();
});

// --- seat maths + counts ---------------------------------------------------

it('computes seats (available/accepted/total) and request counts', function () {
    $trip = Trip::factory()->create(['available_seats' => 2]);

    // Two accepted bookings (2 + 1 = 3 accepted seats) + one pending (not counted).
    SeatRequest::factory()->accepted()->create([
        'trip_id' => $trip->id, 'user_id' => User::factory()->create()->id, 'seats_count' => 2,
    ]);
    SeatRequest::factory()->accepted()->create([
        'trip_id' => $trip->id, 'user_id' => User::factory()->create()->id, 'seats_count' => 1,
    ]);
    SeatRequest::factory()->create([
        'trip_id' => $trip->id, 'user_id' => User::factory()->create()->id, 'seats_count' => 1,
    ]);

    $res = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips')->assertOk();
    $row = collect($res->json('data'))->firstWhere('id', $trip->id);

    expect($row['seats']['available'])->toBe(2)
        ->and($row['seats']['accepted'])->toBe(3)
        ->and($row['seats']['total'])->toBe(5)
        ->and($row['requests_count'])->toBe(3)
        ->and($row['accepted_requests_count'])->toBe(2);
});

// --- driver + vehicle summary ----------------------------------------------

it('includes the driver summary', function () {
    $driver = User::factory()->driver()->create([
        'first_name' => 'Omar', 'last_name' => 'Saleh', 'phone' => '+905300000123',
    ]);
    $trip = Trip::factory()->create(['driver_id' => $driver->id]);

    $res = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips')->assertOk();
    $row = collect($res->json('data'))->firstWhere('id', $trip->id);

    expect($row['driver']['id'])->toBe($driver->id)
        ->and($row['driver']['full_name'])->toBe('Omar Saleh')
        ->and($row['driver']['phone'])->toBe('+905300000123')
        ->and($row['driver']['account_type'])->toBe('driver');
});

it('includes the current driver vehicle when present', function () {
    $driver = User::factory()->driver()->create();
    Vehicle::factory()->for($driver)->create([
        'plate_number' => '424242', 'make' => 'Toyota', 'model' => 'Corolla', 'color' => 'White',
    ]);
    $trip = Trip::factory()->create(['driver_id' => $driver->id]);

    $res = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips')->assertOk();
    $row = collect($res->json('data'))->firstWhere('id', $trip->id);

    expect($row['vehicle']['plate_number'])->toBe('424242')
        ->and($row['vehicle']['make'])->toBe('Toyota')
        ->and($row['vehicle']['model'])->toBe('Corolla')
        ->and($row['vehicle']['color'])->toBe('White');
});

it('returns a null vehicle when the driver has no current vehicle', function () {
    $driver = User::factory()->driver()->create();
    $trip = Trip::factory()->create(['driver_id' => $driver->id]);

    $res = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips')->assertOk();
    $row = collect($res->json('data'))->firstWhere('id', $trip->id);

    expect($row['vehicle'])->toBeNull();
});

// --- empty -----------------------------------------------------------------

it('returns an empty data array when nothing matches', function () {
    Trip::factory()->count(2)->create(['status' => Trip::STATUS_PUBLISHED]);

    $res = $this->withToken(adminTripsListToken())->getJson('/v1/admin/trips?status=expired')->assertOk();
    expect($res->json('data'))->toHaveCount(0)
        ->and($res->json('meta.total'))->toBe(0);
});
