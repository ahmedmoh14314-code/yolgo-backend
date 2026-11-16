<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Trip;
use App\Models\Vehicle;
use App\Support\Geo\TurkeyProvinces;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin trip-list row — light but operational. Every value is pre-loaded/
 * computed by AdminTripQueryService::paginate(), so this resource never queries:
 *   - driver summary + vehicle from the eager-loaded driver.vehicle relation,
 *   - requests_count / accepted_requests_count from withCount,
 *   - accepted_seats_count from withSum.
 *
 * Seats: `available` is the REMAINING seat column; `accepted` is the summed
 * accepted seats_count; `total` is derived (available + accepted) — there is no
 * stored total-seats column.
 *
 * The `vehicle` block is the driver's CURRENT vehicle, NOT a per-trip snapshot
 * (trips have no vehicle FK). Null when the driver currently has no vehicle.
 *
 * @mixin Trip
 */
final class AdminTripListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Trip $trip */
        $trip = $this->resource;
        $driver = $trip->driver;
        $vehicle = $driver?->vehicle;

        $available = (int) $trip->available_seats;
        $acceptedSeats = (int) ($trip->accepted_seats_count ?? 0);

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

            'price' => $this->price,
            'currency' => $this->currency,
            'is_women_only' => (bool) $this->is_women_only,

            'seats' => [
                'available' => $available,
                'accepted' => $acceptedSeats,
                'total' => $available + $acceptedSeats,
            ],

            'requests_count' => (int) ($this->requests_count ?? 0),
            'accepted_requests_count' => (int) ($this->accepted_requests_count ?? 0),

            'driver' => $driver === null ? null : [
                'id' => $driver->id,
                'full_name' => trim($driver->first_name.' '.$driver->last_name),
                'phone' => $driver->phone,
                'account_type' => $driver->account_type,
                'is_suspended' => $driver->isSuspended(),
            ],

            // Driver's CURRENT vehicle (not a per-trip snapshot); null if none.
            'vehicle' => $this->vehicleSummary($vehicle),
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

        return [
            'plate_number' => $vehicle->plate_number,
            'make' => $vehicle->make,
            'model' => $vehicle->model,
            'color' => $vehicle->color,
        ];
    }
}
