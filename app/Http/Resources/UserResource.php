<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use App\Services\Driver\DriverEligibilityService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string $phone
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $phone_verified_at
 * @property string|null $profile_photo_path
 * @property string $account_type
 * @property Carbon $created_at
 */
final class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $eligibilityService = app(DriverEligibilityService::class);
        $eligibility = $eligibilityService->check($user);

        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            // UI language for notifications/emails sent to this user (null = default).
            'locale' => $this->locale,
            'account_type' => $this->account_type,
            // Lets the client tell a password account from a Google-only one,
            // so it can route to the email-code flow instead of asking for a
            // "current password" the user has never had. Placed beside
            // account_type deliberately — see User::hasUsablePassword().
            'has_usable_password' => $user->hasUsablePassword(),
            'email_verified' => $this->email_verified_at !== null,
            'phone_verified' => $this->phone_verified_at !== null,
            'profile_photo_url' => $user->profilePhotoUrl(),
            'can_publish' => $eligibility['can_publish'],
            'driver_onboarding_step' => $eligibilityService->onboardingStep($user),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
