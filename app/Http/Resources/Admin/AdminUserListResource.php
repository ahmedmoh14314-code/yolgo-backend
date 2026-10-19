<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Light admin user-list row. Deliberately NOT the mobile UserResource (which
 * calls DriverEligibilityService per row = 2 queries each). Counts come from
 * the query service's withCount; no vehicle/ratings/history here (detail only).
 *
 * @mixin User
 */
final class AdminUserListResource extends JsonResource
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
            'full_name' => trim($this->first_name.' '.$this->last_name),
            'email' => $this->email,
            'phone' => $this->phone,
            'account_type' => $this->account_type,
            'email_verified' => $this->email_verified_at !== null,
            'phone_verified' => $this->phone_verified_at !== null,
            'profile_photo_url' => $user->profilePhotoUrl(),
            'created_at' => $this->created_at?->toIso8601String(),
            'trips_count' => (int) ($this->trips_count ?? 0),
            'bookings_count' => (int) ($this->seat_requests_count ?? 0),

            // Suspension (current state only — never the reason/note here).
            'is_suspended' => $user->isSuspended(),
            'suspended_at' => $this->suspended_at?->toIso8601String(),
            'suspended_until' => $this->suspended_until?->toIso8601String(),
        ];
    }
}
