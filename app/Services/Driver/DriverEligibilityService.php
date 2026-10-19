<?php

declare(strict_types=1);

namespace App\Services\Driver;

use App\Models\User;
use App\Models\Vehicle;

/**
 * Single source of truth for "can this user publish a trip?".
 *
 * Both the /me endpoint and the future trip-create endpoint call the same
 * check() method. The mobile app reads `can_publish` from the server response
 * and never decides eligibility locally.
 *
 * See docs/trust-sensitive-areas.md § 3.
 */
final class DriverEligibilityService
{
    /**
     * True when the vehicle has at least one photo. Accepts BOTH transports:
     *   - the legacy single `vehicles.photo_path` column (never written by
     *     current clients but may still be populated in historical rows)
     *   - the new `vehicle_photos` table (multi-photo, written by
     *     POST /v1/driver/vehicle/photos)
     *
     * Keeping both means the eligibility gate stays correct during and
     * after the migration window.
     */
    private function vehicleHasPhoto(Vehicle $vehicle): bool
    {
        if ($vehicle->photo_path !== null && $vehicle->photo_path !== '') {
            return true;
        }

        return $vehicle->photos()->exists();
    }

    /**
     * @return array{can_publish: bool, blockers: list<string>}
     */
    public function check(User $user): array
    {
        // Riders can never publish — account_type is the first gate.
        if (! $user->isDriver()) {
            return [
                'can_publish' => false,
                'blockers' => ['not_a_driver'],
            ];
        }

        $blockers = [];

        if (! $user->hasVerifiedEmail()) {
            $blockers[] = 'email_not_verified';
        }

        // v1 PUBLISH POLICY — phone verification is intentionally NOT a
        // publish blocker for v1. The phone OTP feature exists and works,
        // but the WhatsApp/OTP send+verify flow needs more production
        // hardening before we gate trip publishing on it. Email
        // verification remains REQUIRED (see email_not_verified above).
        // This is a deliberate, documented product decision — NOT an
        // accidental disablement. See docs/trust-sensitive-areas.md.
        //
        // TODO (post-v1): once OTP/WhatsApp is production-ready, re-enable
        // the block below so phone verification is required to publish.
        // if (! $user->hasVerifiedPhone()) {
        //     $blockers[] = 'phone_not_verified';
        // }

        if ($user->profile_photo_path === null || $user->profile_photo_path === '') {
            $blockers[] = 'profile_photo_missing';
        }

        if ($user->vehicle === null) {
            $blockers[] = 'vehicle_missing';
        } elseif (! $this->vehicleHasPhoto($user->vehicle)) {
            // Car photo is REQUIRED to publish. This aligns can_publish with
            // the onboarding 'car_photo' step (previously a driver could
            // publish with a vehicle but no photo). vehicleHasPhoto() accepts
            // both the legacy column and the vehicle_photos table.
            $blockers[] = 'vehicle_photos_missing';
        }

        return [
            'can_publish' => $blockers === [],
            'blockers' => $blockers,
        ];
    }

    /**
     * Compute which driver onboarding step the user needs to complete next.
     * Returns null when onboarding is complete (or user is a rider).
     */
    public function onboardingStep(User $user): ?string
    {
        if (! $user->isDriver()) {
            return null;
        }

        if ($user->profile_photo_path === null || $user->profile_photo_path === '') {
            return 'photo';
        }

        if ($user->vehicle === null) {
            return 'vehicle';
        }

        if (! $this->vehicleHasPhoto($user->vehicle)) {
            return 'car_photo';
        }

        return null;
    }
}
