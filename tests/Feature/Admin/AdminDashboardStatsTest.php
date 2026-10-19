<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Trip;
use App\Models\User;

it('returns the v1 dashboard stat counts', function () {
    // 3 drivers + 2 riders = 5 users. Trips below reuse $driver, so they add
    // no extra users (TripFactory would otherwise create one per trip).
    $driver = User::factory()->driver()->create();
    User::factory()->driver()->count(2)->create();
    User::factory()->count(2)->create();

    $mk = fn (string $status, $departureAt) => Trip::factory()->create([
        'driver_id' => $driver->id,
        'status' => $status,
        'departure_at' => $departureAt,
    ]);

    // Active (non-terminal), not today:
    $mk(Trip::STATUS_PUBLISHED, now()->addDays(2));
    $mk(Trip::STATUS_FULL, now()->addDays(2));
    $mk(Trip::STATUS_IN_PROGRESS, now()->addDays(2));
    // Terminal (not active), not today:
    $mk(Trip::STATUS_COMPLETED, now()->subDays(2));
    $mk(Trip::STATUS_CANCELLED, now()->subDays(2));
    // Departing today: one active (also counts as active), one terminal:
    $mk(Trip::STATUS_PUBLISHED, now());
    $mk(Trip::STATUS_COMPLETED, now());

    $admin = AdminUser::factory()->create();
    $token = $admin->createToken('admin-panel', ['admin'])->plainTextToken;

    $this->withToken($token)->getJson('/v1/admin/dashboard/stats')
        ->assertOk()
        ->assertJsonPath('data.users_count', 5)
        ->assertJsonPath('data.drivers_count', 3)
        ->assertJsonPath('data.riders_count', 2)
        ->assertJsonPath('data.active_trips_count', 4)   // 3 future-active + the published-today
        ->assertJsonPath('data.trips_today_count', 2);   // both departing today, any status
});

it('requires admin auth for dashboard stats', function () {
    $this->getJson('/v1/admin/dashboard/stats')->assertUnauthorized();
});

it('allows both moderator and super_admin to read stats', function () {
    $moderator = AdminUser::factory()->create();
    $superAdmin = AdminUser::factory()->superAdmin()->create();

    foreach ([$moderator, $superAdmin] as $admin) {
        $token = $admin->createToken('admin-panel', ['admin'])->plainTextToken;
        $this->withToken($token)->getJson('/v1/admin/dashboard/stats')->assertOk();
    }
});
