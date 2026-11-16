<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Trip;
use App\Models\User;
use App\Support\Geo\TurkeyProvinces;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $origin_city
 * @property string $origin_area
 * @property string $destination_city
 * @property string $destination_area
 * @property Carbon $departure_at
 * @property int $available_seats
 * @property int $price
 * @property string|null $notes
 * @property string $status
 * @property Carbon $created_at
 * @property-read User $driver
 * @property-read int|null $seat_requests_count
 * @property-read int|null $accepted_seats_count
 */
final class TripResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $driver = $this->driver;
        $vehicle = $driver->relationLoaded('vehicle') ? $driver->vehicle : null;

        return [
            'id' => $this->id,
            'driver' => [
                'id' => $driver->id,
                'first_name' => $driver->first_name,
                'last_name' => $driver->last_name,
                'profile_photo_url' => $driver->profilePhotoUrl(),
            ],
            // Vehicle on the driver — exposed so riders can see the
            // car photos + features on TripDetails. Always rendered
            // (null when the driver has no vehicle registered, which
            // shouldn't happen in practice since eligibility requires
            // one, but we defend against it).
            'vehicle' => $vehicle ? [
                'id' => $vehicle->id,
                'make' => $vehicle->make,
                'model' => $vehicle->model,
                'color' => $vehicle->color,
                'seat_count' => $vehicle->seat_count,
                'year' => $vehicle->year,
                'features' => $vehicle->features ?? [],
                'photos' => VehiclePhotoResource::collection(
                    $vehicle->relationLoaded('photos')
                        ? $vehicle->photos
                        : $vehicle->photos()->get()
                ),
                'photo_url' => $vehicle->photoUrl(),
            ] : null,
            'origin_city' => $this->origin_city,
            'origin_city_name' => TurkeyProvinces::name($this->origin_city),
            'origin_area' => $this->origin_area,
            'destination_city' => $this->destination_city,
            'destination_city_name' => TurkeyProvinces::name($this->destination_city),
            'destination_area' => $this->destination_area,
            'departure_at' => $this->departure_at->toIso8601String(),
            'available_seats' => $this->available_seats,
            // Total seats offered on THIS trip (remaining + accepted).
            // Loaded via withSum on list/detail queries; falls back to
            // available_seats when the sum wasn't loaded (no accepts).
            'total_seats' => $this->available_seats + (int) ($this->accepted_seats_count ?? 0),
            'price' => $this->price,
            'currency' => $this->currency ?? Trip::CURRENCY_TRY,
            'notes' => $this->notes,
            'features' => $this->features ?? [],
            'is_women_only' => (bool) $this->is_women_only,
            'status' => $this->status,
            // Audit timestamps from the auto-expire scheduler. NULL on
            // driver-initiated transitions; non-NULL only when the
            // trips:expire-stale command flipped the status.
            'expired_at' => $this->expired_at?->toIso8601String(),
            'auto_completed_at' => $this->auto_completed_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'requests_count' => $this->whenCounted('seatRequests'),
        ];
    }
}
