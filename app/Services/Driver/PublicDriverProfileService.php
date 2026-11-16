<?php

declare(strict_types=1);

namespace App\Services\Driver;

use App\Models\DriverRating;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;

/**
 * Assembles the read-only public driver profile (aggregate rating, recent
 * ratings, the caller's rate-eligibility, trip count, vehicle). Shaping is
 * owned by PublicDriverProfileResource; this service only gathers the data.
 */
final class PublicDriverProfileService
{
    /**
     * @return array{driver: User, stats: array<string, mixed>, rate_context: array{can_rate: bool, seat_request_id: int|null, existing: array<string, mixed>|null}}
     */
    public function profileFor(User $caller, int $driverId): array
    {
        /** @var User $driver */
        $driver = User::with(['vehicle.photos'])->findOrFail($driverId);

        // Serve the profile for anyone who is — or WAS — a driver. Switching
        // to rider preserves published trips and the (soft-archived) vehicle,
        // so those trips stay in the feed and the profile must remain
        // reachable. Only a user with no driver footprint at all is genuinely
        // "not a driver" → 404 (don't confirm the account otherwise).
        $isOrWasDriver = $driver->account_type === 'driver'
            || $driver->vehicle !== null
            || $driver->trips()->exists();

        if (! $isOrWasDriver) {
            abort(404);
        }

        $aggregate = DriverRating::where('driver_user_id', $driver->id)
            ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as cnt')
            ->first();
        $avg = $aggregate && $aggregate->cnt > 0
            ? round((float) $aggregate->avg_rating, 2)
            : null;
        $count = (int) ($aggregate->cnt ?? 0);

        $recent = DriverRating::with('rater:id,first_name,last_name')
            ->where('driver_user_id', $driver->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (DriverRating $r): array => [
                'id' => $r->id,
                'rating' => $r->rating,
                'comment' => $r->comment,
                'created_at' => $r->created_at->toIso8601String(),
                'rater_display_name' => $this->displayName(
                    $r->rater?->first_name ?? '',
                    $r->rater?->last_name ?? '',
                ),
            ])
            ->values()
            ->all();

        return [
            'driver' => $driver,
            'stats' => [
                'trips_count' => $driver->trips()->count(),
                'rating' => ['average' => $avg, 'count' => $count],
                'recent_ratings' => $recent,
            ],
            'rate_context' => $this->computeRateContext($caller, $driver),
        ];
    }

    /**
     * Decides whether the caller can rate this driver right now: they must
     * hold an accepted seat request on a *completed* trip owned by the driver.
     * Mirrors the write-side gate in RatingService so the client only surfaces
     * the action for rides that actually happened.
     *
     * @return array{can_rate: bool, seat_request_id: int|null, existing: array<string, mixed>|null}
     */
    private function computeRateContext(User $caller, User $driver): array
    {
        if ($caller->id === $driver->id) {
            return ['can_rate' => false, 'seat_request_id' => null, 'existing' => null];
        }

        $eligible = SeatRequest::query()
            ->where('user_id', $caller->id)
            ->where('status', SeatRequest::STATUS_ACCEPTED)
            ->whereHas('trip', fn ($q) => $q->where('driver_id', $driver->id)
                ->where('status', Trip::STATUS_COMPLETED))
            ->orderByDesc('id')
            ->first();

        if ($eligible === null) {
            return ['can_rate' => false, 'seat_request_id' => null, 'existing' => null];
        }

        $existing = DriverRating::where('rater_user_id', $caller->id)
            ->where('seat_request_id', $eligible->id)
            ->first();

        return [
            'can_rate' => true,
            'seat_request_id' => $eligible->id,
            'existing' => $existing === null ? null : [
                'id' => $existing->id,
                'rating' => $existing->rating,
                'comment' => $existing->comment,
            ],
        ];
    }

    private function displayName(string $first, string $last): string
    {
        $first = trim($first);
        $last = trim($last);
        if ($first === '' && $last === '') {
            return __('common.fallback_user_name');
        }
        $initial = $last !== '' ? mb_substr($last, 0, 1).'.' : '';

        return trim($first.' '.$initial);
    }
}
