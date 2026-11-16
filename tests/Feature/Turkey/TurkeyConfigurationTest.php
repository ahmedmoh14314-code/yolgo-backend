<?php

declare(strict_types=1);

use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => test()->withoutMiddleware(ThrottleRequests::class));

function turkeyRegister(string $phone, string $email): TestResponse
{
    return test()->postJson('/v1/auth/register', [
        'account_type' => 'rider',
        'first_name' => 'Ayşe',
        'last_name' => 'Yılmaz',
        'email' => $email,
        'phone' => $phone,
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);
}

it('stores a locally formatted Turkish mobile number in E.164', function () {
    turkeyRegister('0532 123 45 67', 'ayse@example.com')->assertCreated();

    expect(User::where('email', 'ayse@example.com')->value('phone'))->toBe('+905321234567');
});

it('treats the same number in another format as a duplicate', function () {
    turkeyRegister('+90 532 123 45 67', 'first@example.com')->assertCreated();

    turkeyRegister('05321234567', 'second@example.com')
        ->assertStatus(422)
        ->assertJsonPath('error.details.0.field', 'phone');
});

it('rejects non-Turkish mobile numbers with an English message', function (string $phone) {
    turkeyRegister($phone, 'x@example.com')
        ->assertStatus(422)
        ->assertJsonPath('error.details.0.field', 'phone')
        ->assertJsonPath('error.details.0.message', 'Enter a valid Turkish mobile number, for example +90 532 123 45 67.');
})->with(['syrian' => '+963912345678', 'landline' => '+902121234567']);

it('normalizes the phone on profile update too', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/v1/auth/me', ['phone' => '0555 444 33 22'])->assertOk();

    expect($user->fresh()->phone)->toBe('+905554443322');
});

function turkeyDriver(): User
{
    $driver = User::factory()->driver()->create(['profile_photo_path' => 'photos/d.jpg']);
    Vehicle::factory()->for($driver)->withPhoto()->create(['seat_count' => 4]);

    return $driver;
}

function turkeyTripPayload(array $overrides = []): array
{
    return array_merge([
        'origin_city' => 'istanbul',
        'origin_area' => 'Kadıköy',
        'destination_city' => 'ankara',
        'destination_area' => 'Kızılay',
        'departure_at' => Carbon::now()->addDays(2)->toIso8601String(),
        'available_seats' => 3,
        'price' => 450,
    ], $overrides);
}

it('defaults new trips to Turkish lira', function () {
    Sanctum::actingAs(turkeyDriver());

    $this->withHeader('Idempotency-Key', 'try-default')
        ->postJson('/v1/trips', turkeyTripPayload())
        ->assertCreated()
        ->assertJsonPath('data.currency', 'TRY')
        ->assertJsonPath('data.price', 450);
});

it('rejects the inherited Syrian pound and US dollar for new trips', function (string $currency) {
    Sanctum::actingAs(turkeyDriver());

    $this->withHeader('Idempotency-Key', 'cur-'.$currency)
        ->postJson('/v1/trips', turkeyTripPayload(['currency' => $currency]))
        ->assertStatus(422)
        ->assertJsonPath('error.details.0.field', 'currency');
})->with(['SYP', 'USD']);

it('keeps prices as whole lira within the shared maximum', function () {
    Sanctum::actingAs(turkeyDriver());

    $this->withHeader('Idempotency-Key', 'price-float')
        ->postJson('/v1/trips', turkeyTripPayload(['price' => 450.5]))
        ->assertStatus(422);

    $this->withHeader('Idempotency-Key', 'price-max')
        ->postJson('/v1/trips', turkeyTripPayload(['price' => Trip::PRICE_MAX + 1]))
        ->assertStatus(422);
});

it('still reads legacy trips stored in another currency', function () {
    $trip = Trip::factory()->create(['currency' => Trip::CURRENCY_SYP, 'departure_at' => now()->addDay()]);

    $this->getJson("/v1/trips/{$trip->id}")->assertOk()->assertJsonPath('data.currency', 'SYP');
});

it('exposes the Turkey country configuration separately from language', function () {
    expect(config('yolgo.country'))->toBe([
        'code' => 'TR',
        'dial_code' => '+90',
        'currency' => 'TRY',
        'timezone' => 'Europe/Istanbul',
    ])->and(config('app.default_locale'))->toBe('en');
});
