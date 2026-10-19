<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin driver-list row. Richer than the user list (drivers are an operational
 * view: vehicle + rating + trip counts) but still N+1-free — every value is
 * pre-loaded/computed by AdminDriverQueryService::paginate():
 *   - vehicle fields from the eager-loaded vehicle.photos relation,
 *   - trips_count / completed_trips_count from withCount,
 *   - rating_average / rating_count from the post-pagination grouped query.
 * No eligibility, no history, no PII beyond the support-needed email/phone/plate.
 *
 * @mixin User
 */
final class AdminDriverListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $vehicle = $user->vehicle;

        return [
            'id' => $this->id,
            'full_name' => trim($this->first_name.' '.$this->last_name),
            'phone' => $this->phone,
            'email' => $this->email,
            'profile_photo_url' => $user->profilePhotoUrl(),
            'account_type' => $this->account_type,
            'email_verified' => $this->email_verified_at !== null,
            'phone_verified' => $this->phone_verified_at !== null,
            'is_suspended' => $user->isSuspended(),

            // Vehicle snapshot (null-safe — a driver may qualify via trips only).
            'has_vehicle' => $vehicle !== null,
            'has_vehicle_photo' => $this->hasVehiclePhoto($vehicle),
            'vehicle_archived' => $vehicle?->isArchived() ?? false,
            'plate_number' => $vehicle?->plate_number,
            'make' => $vehicle?->make,
            'model' => $vehicle?->model,
            'color' => $vehicle?->color,

            // Aggregates (no comment text — feedback is PII).
            'rating_average' => $this->rating_average,
            'rating_count' => (int) ($this->rating_count ?? 0),
            'trips_count' => (int) ($this->trips_count ?? 0),
            'completed_trips_count' => (int) ($this->completed_trips_count ?? 0),

            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * has_vehicle_photo reflects BOTH sources: the legacy photo_path column and
     * the (pre-loaded) vehicle_photos rows.
     */
    private function hasVehiclePhoto(?Vehicle $vehicle): bool
    {
        if ($vehicle === null) {
            return false;
        }

        return ($vehicle->photo_path !== null && $vehicle->photo_path !== '')
            || ($vehicle->relationLoaded('photos') && $vehicle->photos->isNotEmpty());
    }
}
