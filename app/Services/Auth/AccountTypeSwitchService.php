<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use App\Models\Vehicle;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Switches a user between rider and driver mode at runtime.
 *
 * Product rules (locked):
 *   - Free, instant toggle in both directions, no cooldown / no limit.
 *   - account_type is sensitive — set explicitly here, NEVER mass-assigned
 *     (mirrors AuthService::register).
 *   - Switching to driver does NOT fake completion. driver_onboarding_step
 *     and can_publish stay computed from real data by
 *     DriverEligibilityService, so an incomplete driver still has to finish
 *     onboarding before publishing, and a returning driver with intact data
 *     is complete automatically.
 *   - Switching to rider NEVER deletes the vehicle, vehicle photos, or
 *     trips. The vehicle is soft-archived (archived_at) so it can be reused
 *     later; published trips keep showing it because the row is preserved.
 *
 * Self-dealing is enforced at the individual ACTIONS (booking, accepting,
 * contact reveal, rating) server-side — NOT by this toggle. See
 * SeatRequestService, ContactService, PublicDriverController.
 *
 * See docs/trust-sensitive-areas.md.
 */
final class AccountTypeSwitchService
{
    public const TYPE_RIDER = 'rider';

    public const TYPE_DRIVER = 'driver';

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function switch(User $user, string $target): User
    {
        // Idempotent no-op when the user is already in the target mode —
        // never touch the vehicle archive marker in that case.
        if ($user->account_type === $target) {
            return $user->fresh();
        }

        return DB::transaction(function () use ($user, $target): User {
            // Direct attribute set (NOT mass assignment) — account_type is
            // intentionally outside $fillable.
            $user->account_type = $target;
            $user->save();

            // The vehicle row is preserved across every switch. We only
            // toggle its archive marker so the data is reusable: archive on
            // the way to rider, un-archive (reuse) on the way to driver.
            $vehicle = Vehicle::where('user_id', $user->id)->first();

            if ($vehicle !== null) {
                if ($target === self::TYPE_DRIVER) {
                    if ($vehicle->archived_at !== null) {
                        $vehicle->archived_at = null;
                        $vehicle->save();
                    }
                } else { // → rider
                    if ($vehicle->archived_at === null) {
                        $vehicle->archived_at = now();
                        $vehicle->save();
                    }
                }
            }

            $this->auditLogger->record('trust.transition.account_type.switched', $user->id, $user->id, [
                'to' => $target,
                'had_vehicle' => $vehicle !== null,
            ]);

            return $user->fresh();
        });
    }
}
