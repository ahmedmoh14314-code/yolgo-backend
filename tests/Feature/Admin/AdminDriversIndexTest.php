<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\DriverRating;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;

/** Issue an admin token carrying the `admin` ability. */
function adminDriversListToken(?AdminUser $admin = null): string
{
    return ($admin ?? AdminUser::factory()->create())
        ->createToken('test', ['admin'])->plainTextToken;
}

// --- authorization ---------------------------------------------------------

it('rejects an unauthenticated request', function () {
    $this->getJson('/v1/admin/drivers')->assertUnauthorized();
});

it('rejects an AdminUser token without the admin ability', function () {
    $token = AdminUser::factory()->create()->createToken('weak', [])->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/drivers')->assertForbidden();
});

it('rejects a mobile User token', function () {
    $token = User::factory()->create()->createToken('mobile')->plainTextToken;
    $this->withToken($token)->getJson('/v1/admin/drivers')->assertUnauthorized();
});

it('allows a moderator', function () {
    $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers')->assertOk();
});

it('allows a super_admin', function () {
    $this->withToken(adminDriversListToken(AdminUser::factory()->superAdmin()->create()))
        ->getJson('/v1/admin/drivers')->assertOk();
});

// --- driver scope ----------------------------------------------------------

it('scopes to drivers (current, vehicle-only, former-with-trips) and excludes pure riders', function () {
    $driver = User::factory()->driver()->create();              // account_type=driver

    $vehicleOnly = User::factory()->create();                   // rider type, but has a vehicle
    Vehicle::factory()->archived()->for($vehicleOnly)->create();

    $formerWithTrips = User::factory()->create();               // rider type, but has trips as driver
    Trip::factory()->create(['driver_id' => $formerWithTrips->id]);

    $pureRider = User::factory()->create();                     // no vehicle, no trips

    $res = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers')->assertOk();
    $ids = collect($res->json('data'))->pluck('id')->all();

    expect($ids)->toContain($driver->id)
        ->toContain($vehicleOnly->id)
        ->toContain($formerWithTrips->id)
        ->not->toContain($pureRider->id);
});

// --- pagination + rich row shape -------------------------------------------

it('paginates 15 per page with stable meta and a rich driver row shape', function () {
    User::factory()->driver()->count(20)->create();

    $res = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers')->assertOk();

    $res->assertJsonStructure([
        'data' => [[
            'id', 'full_name', 'phone', 'email', 'profile_photo_url', 'account_type',
            'email_verified', 'phone_verified', 'has_vehicle', 'has_vehicle_photo',
            'vehicle_archived', 'plate_number', 'make', 'model', 'color',
            'rating_average', 'rating_count', 'trips_count', 'completed_trips_count', 'created_at',
        ]],
        'meta' => ['current_page', 'last_page', 'per_page', 'total'],
    ]);
    expect($res->json('meta.per_page'))->toBe(15)
        ->and($res->json('meta.total'))->toBe(20)
        ->and($res->json('data'))->toHaveCount(15);

    $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers?page=2')
        ->assertOk()->assertJsonCount(5, 'data');
});

it('flags has_vehicle_photo from a vehicle_photos row', function () {
    $driver = User::factory()->driver()->create();
    Vehicle::factory()->withPhoto()->for($driver)->create();

    $res = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers')->assertOk();
    expect($res->json('data.0.has_vehicle'))->toBeTrue()
        ->and($res->json('data.0.has_vehicle_photo'))->toBeTrue();
});

// --- search ----------------------------------------------------------------

it('searches by name, email, phone and vehicle plate', function () {
    $zaid = User::factory()->driver()->create([
        'first_name' => 'Zaid', 'last_name' => 'Hello',
        'email' => 'zaid@example.com', 'phone' => '+905300111222',
    ]);
    Vehicle::factory()->for($zaid)->create(['plate_number' => '987654']);

    $other = User::factory()->driver()->create([
        'first_name' => 'Omar', 'email' => 'omar@example.com', 'phone' => '+905300999888',
    ]);
    Vehicle::factory()->for($other)->create(['plate_number' => '111222']);

    foreach (['ZAID', 'zaid@example', '300111', '987654'] as $q) {
        $res = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers?q='.$q)->assertOk();
        expect(collect($res->json('data'))->pluck('id')->all())
            ->toContain($zaid->id)
            ->not->toContain($other->id);
    }
});

it('escapes % so a wildcard search does not match everyone', function () {
    User::factory()->driver()->count(3)->create();

    $res = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers?q=%25')->assertOk();
    expect($res->json('data'))->toHaveCount(0);
});

// --- filters ---------------------------------------------------------------

it('filters by has_vehicle', function () {
    $withVehicle = User::factory()->driver()->create();
    Vehicle::factory()->for($withVehicle)->create();
    $withoutVehicle = User::factory()->driver()->create(); // driver by type, no vehicle

    $has = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers?has_vehicle=1')->assertOk();
    expect(collect($has->json('data'))->pluck('id')->all())
        ->toContain($withVehicle->id)->not->toContain($withoutVehicle->id);

    $hasnt = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers?has_vehicle=0')->assertOk();
    expect(collect($hasnt->json('data'))->pluck('id')->all())
        ->toContain($withoutVehicle->id)->not->toContain($withVehicle->id);
});

it('filters by vehicle_archived', function () {
    $active = User::factory()->driver()->create();
    Vehicle::factory()->for($active)->create();             // archived_at null
    $archived = User::factory()->driver()->create();
    Vehicle::factory()->archived()->for($archived)->create();

    $arch = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers?vehicle_archived=1')->assertOk();
    expect(collect($arch->json('data'))->pluck('id')->all())
        ->toContain($archived->id)->not->toContain($active->id);

    $act = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers?vehicle_archived=0')->assertOk();
    expect(collect($act->json('data'))->pluck('id')->all())
        ->toContain($active->id)->not->toContain($archived->id);
});

it('filters by created date range', function () {
    $old = User::factory()->driver()->create(['created_at' => now()->subDays(10)]);
    $new = User::factory()->driver()->create();

    $cutoff = now()->subDays(5)->toDateString();

    $from = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers?created_from='.$cutoff)->assertOk();
    expect(collect($from->json('data'))->pluck('id')->all())->toContain($new->id)->not->toContain($old->id);

    $to = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers?created_to='.$cutoff)->assertOk();
    expect(collect($to->json('data'))->pluck('id')->all())->toContain($old->id)->not->toContain($new->id);
});

// --- validation ------------------------------------------------------------

it('returns 422 for bad filters', function () {
    $token = adminDriversListToken();
    $this->withToken($token)->getJson('/v1/admin/drivers?has_vehicle=maybe')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/drivers?vehicle_archived=maybe')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/drivers?created_from=2026-01-10&created_to=2026-01-01')->assertStatus(422);
});

it('returns 422 for a non-whitelisted sort (no aggregate sorting)', function () {
    $token = adminDriversListToken();
    $this->withToken($token)->getJson('/v1/admin/drivers?sort=rating_average')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/drivers?sort=completed_trips_count')->assertStatus(422);
    $this->withToken($token)->getJson('/v1/admin/drivers?sort=full_name')->assertStatus(422);
});

it('accepts a whitelisted sort', function () {
    User::factory()->driver()->count(2)->create();
    $token = adminDriversListToken();
    $this->withToken($token)->getJson('/v1/admin/drivers?sort=created_at')->assertOk();
    $this->withToken($token)->getJson('/v1/admin/drivers?sort=-id')->assertOk();
});

// --- list aggregates -------------------------------------------------------

it('computes list rating + completed-trip aggregates (null rating when unrated)', function () {
    $driver = User::factory()->driver()->create();
    Trip::factory()->count(3)->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_COMPLETED]);
    Trip::factory()->count(2)->create(['driver_id' => $driver->id, 'status' => Trip::STATUS_PUBLISHED]);

    $completed = $driver->trips()->where('status', Trip::STATUS_COMPLETED)->get();
    foreach ([0 => 4, 1 => 5] as $i => $stars) {
        $rater = User::factory()->create();
        $sr = SeatRequest::factory()->accepted()->create(['user_id' => $rater->id, 'trip_id' => $completed[$i]->id]);
        DriverRating::create([
            'rater_user_id' => $rater->id,
            'driver_user_id' => $driver->id,
            'seat_request_id' => $sr->id,
            'rating' => $stars,
            'comment' => 'x',
        ]);
    }

    $unrated = User::factory()->driver()->create();

    $res = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers?sort=id')->assertOk();
    $rows = collect($res->json('data'))->keyBy('id');

    expect($rows[$driver->id]['rating_average'])->toBe(4.5)
        ->and($rows[$driver->id]['rating_count'])->toBe(2)
        ->and($rows[$driver->id]['trips_count'])->toBe(5)
        ->and($rows[$driver->id]['completed_trips_count'])->toBe(3)
        ->and($rows[$unrated->id]['rating_average'])->toBeNull()
        ->and($rows[$unrated->id]['rating_count'])->toBe(0)
        ->and($rows[$unrated->id]['completed_trips_count'])->toBe(0);
});

// --- PII + empty -----------------------------------------------------------

it('intentionally exposes email, phone and plate in the list', function () {
    $driver = User::factory()->driver()->create(['email' => 'visible@example.com', 'phone' => '+905300000001']);
    Vehicle::factory()->for($driver)->create(['plate_number' => '424242']);

    $res = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers')->assertOk();
    expect($res->json('data.0.email'))->toBe('visible@example.com')
        ->and($res->json('data.0.phone'))->toBe('+905300000001')
        ->and($res->json('data.0.plate_number'))->toBe('424242');
});

it('returns an empty data array when nothing matches', function () {
    User::factory()->driver()->count(2)->create();

    $res = $this->withToken(adminDriversListToken())->getJson('/v1/admin/drivers?q=nonexistentxyz')->assertOk();
    expect($res->json('data'))->toHaveCount(0)
        ->and($res->json('meta.total'))->toBe(0);
});
