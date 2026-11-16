<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Geo\TurkeyProvinces;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin user detail. Exposes more operational data than the mobile UserResource
 * (deliberately), but NEVER sensitive material: no password/remember_token/
 * google_id/otp/fcm, no chat bodies, no notes/reports/audit, and the rating
 * aggregate carries no comment text. All values are pre-loaded/computed by
 * AdminUserQueryService::detail() — this resource only formats.
 *
 * @mixin User
 */
final class AdminUserDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => trim($this->first_name.' '.$this->last_name),
            'email' => $this->email,
            'phone' => $this->phone,
            'account_type' => $this->account_type,
            'profile_photo_url' => $user->profilePhotoUrl(),
            'created_at' => $this->created_at?->toIso8601String(),

            'email_verified' => $this->email_verified_at !== null,
            'phone_verified' => $this->phone_verified_at !== null,

            // Computed once in the service (not here), so no per-resource queries.
            'can_publish' => (bool) $this->admin_can_publish,
            'driver_onboarding_step' => $this->admin_onboarding_step,

            'vehicle_summary' => $this->vehicleSummary($user->vehicle),

            'recent_trips_as_driver' => $user->recentTripsAsDriver
                ->map(fn (Trip $trip): array => [
                    'id' => $trip->id,
                    'origin_city' => $trip->origin_city,
                    'origin_city_name' => TurkeyProvinces::name($trip->origin_city),
                    'origin_area' => $trip->origin_area,
                    'destination_city' => $trip->destination_city,
                    'destination_city_name' => TurkeyProvinces::name($trip->destination_city),
                    'destination_area' => $trip->destination_area,
                    'status' => $trip->status,
                    'departure_at' => $trip->departure_at?->toIso8601String(),
                    'created_at' => $trip->created_at?->toIso8601String(),
                ])
                ->all(),

            'recent_bookings_as_rider' => $user->recentBookingsAsRider
                ->map(fn (SeatRequest $booking): array => [
                    'id' => $booking->id,
                    'status' => $booking->status,
                    'seats_count' => (int) $booking->seats_count,
                    'created_at' => $booking->created_at?->toIso8601String(),
                    'trip' => $booking->trip === null ? null : [
                        'id' => $booking->trip->id,
                        'origin_city' => $booking->trip->origin_city,
                        'origin_city_name' => TurkeyProvinces::name($booking->trip->origin_city),
                        'destination_city' => $booking->trip->destination_city,
                        'destination_city_name' => TurkeyProvinces::name($booking->trip->destination_city),
                        'status' => $booking->trip->status,
                    ],
                ])
                ->all(),

            // Aggregate only — NO comment text (rider feedback is PII).
            'rating_received' => [
                'average' => $this->rating_average,
                'count' => (int) $this->rating_count,
            ],

            // Suspension — admin-only. `note` is the internal detail (NEVER
            // exposed to any mobile response); `suspended_by` is pre-loaded.
            'suspension' => [
                'is_suspended' => $user->isSuspended(),
                'suspended_at' => $this->suspended_at?->toIso8601String(),
                'suspended_until' => $this->suspended_until?->toIso8601String(),
                'reason' => $this->suspension_reason,
                'note' => $this->suspension_note,
                'suspended_by' => $user->suspendedByAdmin === null ? null : [
                    'id' => $user->suspendedByAdmin->id,
                    'full_name' => $user->suspendedByAdmin->fullName(),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function vehicleSummary(?Vehicle $vehicle): ?array
    {
        if ($vehicle === null) {
            return null;
        }

        // has_photo reflects BOTH sources: the legacy photo_path column and the
        // (pre-loaded) vehicle_photos rows.
        $hasPhoto = ($vehicle->photo_path !== null && $vehicle->photo_path !== '')
            || ($vehicle->relationLoaded('photos') && $vehicle->photos->isNotEmpty());

        return [
            'id' => $vehicle->id,
            'make' => $vehicle->make,
            'model' => $vehicle->model,
            'color' => $vehicle->color,
            'plate_number' => $vehicle->plate_number,
            'seat_count' => $vehicle->seat_count,
            'year' => $vehicle->year,
            'archived' => $vehicle->isArchived(),
            'has_photo' => $hasPhoto,
        ];
    }
}
