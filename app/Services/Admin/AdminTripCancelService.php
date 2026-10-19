<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\AdminUser;
use App\Models\Trip;
use App\Services\Trip\TripService;

/**
 * Admin-cancels a trip. REUSES the shared cancellation mechanics from
 * TripService (free seats + the existing TripCancelled notification + lifecycle
 * transition) — authorized by admin authority instead of the owner — and writes
 * one admin audit row. Same status guards as the owner-cancel (published/full
 * only). No duplicated cancellation logic.
 */
final class AdminTripCancelService
{
    public function __construct(
        private readonly TripService $tripService,
        private readonly AdminAuditLogger $audit,
    ) {}

    public function cancel(AdminUser $actor, Trip $trip, string $reason, ?string $ip = null): Trip
    {
        $acceptedRiders = $this->tripService->applyCancellation($trip);

        $this->audit->record(
            actor: $actor,
            action: 'trip.cancelled',
            targetType: 'trip',
            targetId: (int) $trip->getKey(),
            metadata: [
                'reason' => $reason,
                'accepted_riders_affected' => $acceptedRiders->count(),
            ],
            ip: $ip,
        );

        return $trip;
    }
}
