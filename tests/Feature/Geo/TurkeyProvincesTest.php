<?php

declare(strict_types=1);

use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\TripStarted;
use App\Support\Geo\TurkeyProvinces;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => test()->withoutMiddleware(ThrottleRequests::class));

// ── Dataset invariants (mirrored by the mobile app's own test) ───────────

it('contains all 81 provinces with plates 1-81, no duplicates', function () {
    $all = TurkeyProvinces::all();

    expect($all)->toHaveCount(81)
        ->and(collect($all)->pluck('plate')->sort()->values()->all())->toBe(range(1, 81))
        ->and(collect($all)->pluck('name_tr')->unique())->toHaveCount(81)
        ->and(collect($all)->pluck('name_en')->unique())->toHaveCount(81);
});

it('uses stable lowercase ASCII ids', function () {
    foreach (TurkeyProvinces::ids() as $id) {
        expect($id)->toMatch('/^[a-z]+$/');
    }
});

it('places every province inside Turkey', function () {
    foreach (TurkeyProvinces::all() as $p) {
        expect($p['lat'])->toBeGreaterThan(35.8)->toBeLessThan(42.2)
            ->and($p['lng'])->toBeGreaterThan(25.6)->toBeLessThan(44.9);
    }
});

it('keeps Turkish characters in Turkish names and folds them for ids', function (string $id, int $plate, string $tr, string $en) {
    $p = TurkeyProvinces::all()[$id];

    expect($p['plate'])->toBe($plate)
        ->and($p['name_tr'])->toBe($tr)
        ->and($p['name_en'])->toBe($en)
        ->and(TurkeyProvinces::name($id, 'tr'))->toBe($tr)
        ->and(TurkeyProvinces::name($id, 'en'))->toBe($en);
})->with([
    ['istanbul', 34, 'İstanbul', 'Istanbul'],
    ['izmir', 35, 'İzmir', 'Izmir'],
    ['sanliurfa', 63, 'Şanlıurfa', 'Sanliurfa'],
    ['igdir', 76, 'Iğdır', 'Igdir'],
    ['agri', 4, 'Ağrı', 'Agri'],
    ['canakkale', 17, 'Çanakkale', 'Canakkale'],
    ['corum', 19, 'Çorum', 'Corum'],
    ['gumushane', 29, 'Gümüşhane', 'Gumushane'],
    ['mugla', 48, 'Muğla', 'Mugla'],
    ['duzce', 81, 'Düzce', 'Duzce'],
]);

it('returns unknown legacy values unchanged', function () {
    expect(TurkeyProvinces::name('دمشق'))->toBe('دمشق')
        ->and(TurkeyProvinces::name(null))->toBe('')
        ->and(TurkeyProvinces::exists('Istanbul'))->toBeFalse();
});

// ── API behaviour ────────────────────────────────────────────────────────

function geoDriver(): User
{
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->withPhoto()->create(['seat_count' => 4]);

    return $driver;
}

function geoPayload(array $overrides = []): array
{
    return array_merge([
        'origin_city' => 'istanbul',
        'origin_area' => 'Kadıköy',
        'destination_city' => 'sanliurfa',
        'destination_area' => 'Eyyübiye',
        'departure_at' => Carbon::now()->addDays(2)->toIso8601String(),
        'available_seats' => 2,
        'price' => 900,
    ], $overrides);
}

it('creates a trip between province ids and keeps Turkish area text intact', function () {
    Sanctum::actingAs(geoDriver());

    $this->withHeader('Idempotency-Key', 'geo-ok')
        ->postJson('/v1/trips', geoPayload())
        ->assertCreated()
        ->assertJsonPath('data.origin_city', 'istanbul')
        ->assertJsonPath('data.origin_city_name', 'Istanbul')
        ->assertJsonPath('data.destination_city_name', 'Sanliurfa')
        ->assertJsonPath('data.origin_area', 'Kadıköy')
        ->assertJsonPath('data.destination_area', 'Eyyübiye');
});

it('rejects cities outside the province list', function (string $city) {
    Sanctum::actingAs(geoDriver());

    $this->withHeader('Idempotency-Key', 'geo-bad-'.md5($city))
        ->postJson('/v1/trips', geoPayload(['origin_city' => $city]))
        ->assertStatus(422)
        ->assertJsonPath('error.details.0.field', 'origin_city')
        ->assertJsonPath('error.details.0.message', 'Choose a province from the list.');
})->with(['syrian city' => 'دمشق', 'display name instead of id' => 'İstanbul', 'unknown' => 'atlantis']);

it('rejects identical departure and destination provinces', function () {
    Sanctum::actingAs(geoDriver());

    $this->withHeader('Idempotency-Key', 'geo-same')
        ->postJson('/v1/trips', geoPayload(['destination_city' => 'istanbul']))
        ->assertStatus(422)
        ->assertJsonPath('error.details.0.field', 'destination_city')
        ->assertJsonPath('error.details.0.message', 'The destination must be different from the departure city.');
});

it('searches trips by province id regardless of UI language', function () {
    $driver = geoDriver();
    Trip::factory()->create(['driver_id' => $driver->id, 'origin_city' => 'izmir', 'destination_city' => 'ankara', 'departure_at' => now()->addDay()]);
    Trip::factory()->create(['driver_id' => $driver->id, 'origin_city' => 'bursa', 'destination_city' => 'ankara', 'departure_at' => now()->addDay()]);

    config(['app.supported_locales' => ['en', 'tr']]);

    foreach ([[], ['Accept-Language' => 'tr']] as $headers) {
        $this->getJson('/v1/trips?origin_city=izmir&destination_city=ankara', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.origin_city', 'izmir');
    }
});

it('localizes province display names per request without changing stored ids', function () {
    config(['app.supported_locales' => ['en', 'tr']]);
    $trip = Trip::factory()->create(['origin_city' => 'istanbul', 'destination_city' => 'igdir', 'departure_at' => now()->addDay()]);

    $this->withHeader('Accept-Language', 'tr')->getJson("/v1/trips/{$trip->id}")
        ->assertOk()
        ->assertJsonPath('data.origin_city', 'istanbul')
        ->assertJsonPath('data.origin_city_name', 'İstanbul')
        ->assertJsonPath('data.destination_city_name', 'Iğdır');

    expect($trip->fresh()->origin_city)->toBe('istanbul');
});

it('names provinces in push notifications', function () {
    $trip = Trip::factory()->create(['origin_city' => 'konya', 'destination_city' => 'van']);

    $fcm = (new TripStarted($trip, 1))->toFcm(User::factory()->create());

    expect($fcm['body'])->toBe('Your trip from Konya to Van has started.');
});
