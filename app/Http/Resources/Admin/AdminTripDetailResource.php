<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Models\VehiclePhoto;
use App\Support\Geo\TurkeyProvinces;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin trip detail — a read-only Trust & Safety investigation view. Exposes
 * the trip, its driver (with the driver's CURRENT vehicle), a bounded sample of
 * seat requests (riders) with authoritative status/seat totals, lifecycle
 * timestamps, and chat existence/count flags.
 *
 * Deliberately NEVER includes: chat message bodies (only has_messages +
 * message_count), report history, moderation notes, audit logs, rating
 * comments, password/remember_token/google internals, OTP, raw FCM/device
 * tokens, or any admin action affordance.
 *
 * Domain notes:
 *  - `vehicle_summary` is the driver's CURRENT vehicle, NOT a per-trip snapshot
 *    (trips have no vehicle FK). Null when the driver has no current vehicle.
 *  - `seats.available` is the REMAINING seat column; `accepted` is the summed
 *    accepted seats_count; `total` = available + accepted (no stored total).
 *  - `lifecycle` exposes only timestamps that exist on the trips table. There
 *    are no started_at / completed_at columns — they are intentionally absent.
 *  - `notes` / `features` are the driver-authored PUBLIC trip fields, not any
 *    admin/moderation note.
 *
 * All values are pre-loaded/computed by AdminTripQueryService::detail() — this
 * resource only formats.
 *
 * @mixin Trip
 */
final class AdminTripDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Trip $trip */
        $trip = $this->resource;
        $driver = $trip->driver;

        $available = (int) $trip->available_seats;
        $acceptedSeats = (int) $trip->accepted_seats_total;

        return [
            'id' => $this->id,
            'status' => $this->status,

            'origin_city' => $this->origin_city,

            'origin_city_name' => TurkeyProvinces::name($this->origin_city),
            'origin_area' => $this->origin_area,
            'destination_city' => $this->destination_city,
            'destination_city_name' => TurkeyProvinces::name($this->destination_city),
            'destination_area' => $this->destination_area,

            'departure_at' => $this->departure_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            'price' => $this->price,
            'currency' => $this->currency,
            'is_women_only' => (bool) $this->is_women_only,

            // Public, driver-authored trip fields (NOT admin/moderation notes).
            'notes' => $this->notes,
            'features' => $this->features,

            'seats' => [
                'available' => $available,
                'accepted' => $acceptedSeats,
                'total' => $available + $acceptedSeats,
            ],

            // Only timestamps that exist on the table — no started_at/completed_at.
            'lifecycle' => [
                'departure_at' => $this->departure_at?->toIso8601String(),
                'expired_at' => $this->expired_at?->toIso8601String(),
                'auto_completed_at' => $this->auto_completed_at?->toIso8601String(),
            ],

            'driver' => $driver === null ? null : [
                'id' => $driver->id,
                'full_name' => trim($driver->first_name.' '.$driver->last_name),
                'phone' => $driver->phone,
                'email' => $driver->email,
                'account_type' => $driver->account_type,
                'profile_photo_url' => $driver->profilePhotoUrl(),
                'is_suspended' => $driver->isSuspended(),
            ],

            // Driver's CURRENT vehicle (not a per-trip snapshot); null if none.
            'vehicle_summary' => $this->vehicleSummary($driver?->vehicle),

            // Bounded sample (capped at 50, newest first). seat_requests_total /
            // _truncated tell the admin when the sample is partial.
            'seat_requests' => $trip->boundedSeatRequests
                ->map(fn (SeatRequest $sr): array => [
                    'id' => $sr->id,
                    'rider' => $sr->user === null ? null : [
                        'id' => $sr->user->id,
                        'full_name' => trim($sr->user->first_name.' '.$sr->user->last_name),
                        'phone' => $sr->user->phone,
                    ],
                    'seats_count' => (int) ($sr->seats_count ?? 1),
                    'status' => $sr->status,
                    'was_accepted_at' => $sr->was_accepted_at?->toIso8601String(),
                    'created_at' => $sr->created_at?->toIso8601String(),
                ])
                ->all(),
            'seat_requests_total' => (int) $this->seat_requests_total,
            'seat_requests_truncated' => (bool) $this->seat_requests_truncated,

            // Authoritative counts (every status key present, 0 default).
            'seat_request_status_breakdown' => $this->seat_request_status_breakdown,
            'accepted_seats_total' => $acceptedSeats,

            // Existence/count ONLY — no message bodies are ever loaded.
            'chat' => [
                'has_messages' => (bool) $this->chat_has_messages,
                'message_count' => (int) $this->chat_message_count,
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
            'photos' => $vehicle->relationLoaded('photos')
                ? $vehicle->photos->map(fn (VehiclePhoto $photo): array => [
                    'id' => $photo->id,
                    'kind' => $photo->kind,
                    'url' => $photo->url(),
                ])->all()
                : [],
        ];
    }
}
