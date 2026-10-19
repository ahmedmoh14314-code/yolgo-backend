<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Vehicle;
use App\Services\Driver\DriverEligibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function eligibility(): DriverEligibilityService
{
    return new DriverEligibilityService;
}

it('returns can_publish=true when all requirements are met', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($user)->withPhoto()->create();

    $result = eligibility()->check($user);

    expect($result['can_publish'])->toBeTrue();
    expect($result['blockers'])->toBe([]);
});

it('blocks when the vehicle has no photo', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($user)->create(); // vehicle exists but NO photo

    $result = eligibility()->check($user);

    expect($result['can_publish'])->toBeFalse();
    expect($result['blockers'])->toContain('vehicle_photos_missing');
    // vehicle exists → it's the photo that's missing, not the vehicle.
    expect($result['blockers'])->not->toContain('vehicle_missing');
});

it('blocks when email is not verified', function () {
    $user = User::factory()->driver()->emailUnverified()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($user)->create();

    $result = eligibility()->check($user);

    expect($result['can_publish'])->toBeFalse();
    expect($result['blockers'])->toContain('email_not_verified');
});

// v1 PUBLISH POLICY: phone verification is intentionally NOT a publish
// blocker for v1 (deferred until OTP/WhatsApp is production-ready). This
// test asserts that deliberate policy — an email-verified driver with a
// valid profile + vehicle but an UNVERIFIED phone is still publishable.
// It runs (not skipped) so the policy is enforced, not accidental.
it('does NOT block publishing when only phone is unverified (v1: phone gate deferred)', function () {
    $user = User::factory()->driver()->phoneUnverified()->create(['profile_photo_path' => 'photos/test.jpg']);
    Vehicle::factory()->for($user)->withPhoto()->create();

    $result = eligibility()->check($user);

    expect($result['can_publish'])->toBeTrue();
    expect($result['blockers'])->not->toContain('phone_not_verified');
});

it('blocks when profile photo is missing', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => null]);
    Vehicle::factory()->for($user)->create();

    $result = eligibility()->check($user);

    expect($result['can_publish'])->toBeFalse();
    expect($result['blockers'])->toContain('profile_photo_missing');
});

it('blocks when vehicle is missing', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => 'photos/test.jpg']);
    // no vehicle

    $result = eligibility()->check($user);

    expect($result['can_publish'])->toBeFalse();
    expect($result['blockers'])->toContain('vehicle_missing');
});

it('returns all blockers when everything is missing', function () {
    $user = User::factory()->driver()->unverified()->create(['profile_photo_path' => null]);

    $result = eligibility()->check($user);

    expect($result['can_publish'])->toBeFalse();
    expect($result['blockers'])->toContain('email_not_verified');
    // phone_not_verified intentionally omitted — phone is NOT a publish
    // blocker for v1 (deferred; see DriverEligibilityService). Add it back
    // here only when the post-v1 phone gate is re-enabled.
    expect($result['blockers'])->toContain('profile_photo_missing');
    expect($result['blockers'])->toContain('vehicle_missing');
    expect($result['blockers'])->toHaveCount(3);
});

it('treats an empty-string photo path as missing', function () {
    $user = User::factory()->driver()->create(['profile_photo_path' => '']);
    Vehicle::factory()->for($user)->create();

    $result = eligibility()->check($user);

    expect($result['can_publish'])->toBeFalse();
    expect($result['blockers'])->toContain('profile_photo_missing');
});
