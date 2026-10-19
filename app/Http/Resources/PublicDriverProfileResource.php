<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public driver profile shape. Deliberately a CURATED subset — it must not
 * leak the driver's email, phone, or vehicle plate_number/seat_count (which
 * the internal VehicleResource exposes). Only VehiclePhotoResource is reused.
 *
 * Fed by PublicDriverProfileService, which gathers the aggregate stats and
 * the caller's rate-eligibility (passed in, not queried here).
 */
final class PublicDriverProfileResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $stats
     * @param  array{can_rate: bool, seat_request_id: int|null, existing: array<string, mixed>|null}  $rateContext
     */
    public function __construct(
        User $driver,
        private readonly array $stats,
        private readonly array $rateContext,
    ) {
        parent::__construct($driver);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $driver */
        $driver = $this->resource;

        return [
            'id' => $driver->id,
            'first_name' => $driver->first_name,
            'last_name' => $driver->last_name,
            'profile_photo_url' => $driver->profilePhotoUrl(),
            'joined_at' => $driver->created_at?->toIso8601String(),
            'email_verified' => $driver->email_verified_at !== null,
            'phone_verified' => $driver->phone_verified_at !== null,
            'trips_count' => $this->stats['trips_count'],
            'rating' => $this->stats['rating'],
            'recent_ratings' => $this->stats['recent_ratings'],
            'vehicle' => $this->vehicleBlock($driver->vehicle),
            'can_rate' => $this->rateContext['can_rate'],
            'eligible_seat_request_id' => $this->rateContext['seat_request_id'],
            'my_existing_rating' => $this->rateContext['existing'],
        ];
    }

    /**
     * Public vehicle subset — make/model/color/year/features + photos only.
     * NO plate_number, NO seat_count, NO internal id (those stay private).
     *
     * @return array<string, mixed>|null
     */
    private function vehicleBlock(?Vehicle $vehicle): ?array
    {
        if ($vehicle === null) {
            return null;
        }

        return [
            'make' => $vehicle->make,
            'model' => $vehicle->model,
            'color' => $vehicle->color,
            'year' => $vehicle->year,
            'features' => $vehicle->features ?? [],
            'photos' => VehiclePhotoResource::collection(
                $vehicle->relationLoaded('photos') ? $vehicle->photos : $vehicle->photos()->get()
            ),
        ];
    }
}
