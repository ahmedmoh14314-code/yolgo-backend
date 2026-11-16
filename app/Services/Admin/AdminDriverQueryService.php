<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Http\Requests\Admin\AdminDriverIndexRequest;
use App\Models\DriverRating;
use App\Models\Trip;
use App\Models\User;
use App\Services\Driver\DriverEligibilityService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Builds the admin DRIVER list + detail read models. A "driver" is not a
 * separate table — it's a User who is, or WAS, a driver (account_type=driver OR
 * has a vehicle OR has trips as driver), mirroring PublicDriverProfileService.
 * The same scope gates both the list and the detail (a pure rider is excluded
 * from the list and 404s on detail).
 *
 * Perf contract (no N+1, pagination-safe):
 *  - trips_count / completed_trips_count come from withCount (free, pagination
 *    COUNT(*)-wrapper safe).
 *  - vehicle summary fields come from a single eager-load of vehicle.photos.
 *  - rating_average / rating_count are computed AFTER paginate() with ONE
 *    grouped query over the current page's ids — NOT an addSelect correlated
 *    subquery (which would break the paginator's COUNT(*) wrapper).
 */
final class AdminDriverQueryService
{
    private const PAGE_SIZE = 15;

    private const RECENT_LIMIT = 10;

    /** Whitelisted sort param => [column, direction]. No aggregate sorting. */
    private const SORTS = [
        'created_at' => ['created_at', 'asc'],
        '-created_at' => ['created_at', 'desc'],
        'id' => ['id', 'asc'],
        '-id' => ['id', 'desc'],
    ];

    /** Every trip status, so the breakdown always carries all keys (0 default). */
    private const TRIP_STATUSES = [
        Trip::STATUS_PUBLISHED,
        Trip::STATUS_FULL,
        Trip::STATUS_IN_PROGRESS,
        Trip::STATUS_COMPLETED,
        Trip::STATUS_CANCELLED,
        Trip::STATUS_EXPIRED,
    ];

    public function __construct(
        private readonly DriverEligibilityService $eligibility,
    ) {}

    public function paginate(AdminDriverIndexRequest $request): LengthAwarePaginator
    {
        $query = User::query()
            ->where(fn (Builder $scope) => $this->scopeToDrivers($scope))
            // Vehicle summary + has_vehicle_photo: one eager-load for the page.
            ->with(['vehicle.photos'])
            // Counts via withCount — pagination COUNT(*)-wrapper safe.
            ->withCount([
                'trips',
                'trips as completed_trips_count' => fn ($q) => $q->where('status', Trip::STATUS_COMPLETED),
            ]);

        if ($request->filled('q')) {
            $pattern = '%'.$this->escapeLike((string) $request->input('q')).'%';
            $query->where(function ($group) use ($pattern): void {
                foreach (['first_name', 'last_name', 'email', 'phone'] as $column) {
                    // ESCAPE '!' is honoured by both MySQL (prod) and SQLite
                    // (tests), so a literal % or _ in the term can't act as a
                    // wildcard. LIKE is case-insensitive (ci collation / SQLite).
                    $group->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [$pattern]);
                }
                // Plate is on the related vehicle — orWhereHas (not orWhereRaw
                // on the base table) so drivers without a vehicle don't break.
                $group->orWhereHas('vehicle', fn ($v) => $v->whereRaw("plate_number LIKE ? ESCAPE '!'", [$pattern]));
            });
        }

        if ($request->has('has_vehicle') && $request->input('has_vehicle') !== null) {
            $request->boolean('has_vehicle')
                ? $query->whereHas('vehicle')
                : $query->whereDoesntHave('vehicle');
        }

        if ($request->has('vehicle_archived') && $request->input('vehicle_archived') !== null) {
            $archived = $request->boolean('vehicle_archived');
            $query->whereHas('vehicle', fn ($v) => $archived
                ? $v->whereNotNull('archived_at')
                : $v->whereNull('archived_at'));
        }

        if ($request->filled('created_from')) {
            $query->whereDate('created_at', '>=', $request->date('created_from'));
        }
        if ($request->filled('created_to')) {
            $query->whereDate('created_at', '<=', $request->date('created_to'));
        }

        // Default: newest first. The FormRequest `in:` rule already 422s junk;
        // the ?? is a defensive fallback only.
        [$column, $direction] = self::SORTS[(string) $request->input('sort')] ?? self::SORTS['-created_at'];
        $query->orderBy($column, $direction);

        $paginator = $query->paginate(self::PAGE_SIZE);
        $this->attachRatingAggregates($paginator->getCollection());

        return $paginator;
    }

    /**
     * Load one driver fully shaped for the detail endpoint. findOrFail() lets
     * the existing 404 envelope handle a missing id; the driver-scope assert
     * 404s a pure rider (don't confirm the account otherwise). Every relation /
     * aggregate is bounded and gathered here so the resource never queries.
     */
    public function detail(int $id): User
    {
        $user = User::with(['vehicle.photos', 'suspendedByAdmin'])->findOrFail($id);

        // Same is-or-was-driver rule as the list scope + PublicDriverProfileService.
        $isOrWasDriver = $user->account_type === 'driver'
            || $user->vehicle !== null
            || $user->trips()->exists();
        if (! $isOrWasDriver) {
            abort(404);
        }

        $user->setRelation(
            'recentTripsAsDriver',
            $user->trips()->latest('departure_at')->limit(self::RECENT_LIMIT)->get(),
        );

        // Recent rating summaries — NO comment (rider feedback is PII). The
        // explicit select() guarantees the comment column is never even loaded.
        $recentRatings = DriverRating::query()
            ->with('rater:id,first_name,last_name')
            ->where('driver_user_id', $id)
            ->orderByDesc('id')
            ->limit(self::RECENT_LIMIT)
            ->get(['id', 'driver_user_id', 'rater_user_id', 'rating', 'created_at'])
            ->map(fn (DriverRating $r): array => [
                'rating' => $r->rating,
                'created_at' => $r->created_at?->toIso8601String(),
                'rater_display_name' => $this->displayName(
                    $r->rater?->first_name ?? '',
                    $r->rater?->last_name ?? '',
                ),
            ])
            ->all();
        $user->setAttribute('recent_ratings', $recentRatings);

        // Trip status breakdown: one grouped query, normalised so every status
        // key is present (0 when the driver has none of that status).
        $counts = Trip::where('driver_id', $id)
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) as cnt')
            ->pluck('cnt', 'status');
        $breakdown = [];
        foreach (self::TRIP_STATUSES as $status) {
            $breakdown[$status] = (int) ($counts[$status] ?? 0);
        }
        $user->setAttribute('trip_status_breakdown', $breakdown);

        $aggregate = DriverRating::where('driver_user_id', $id)
            ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as cnt')
            ->first();
        $count = (int) ($aggregate->cnt ?? 0);
        $user->setAttribute('rating_average', $count > 0 ? round((float) $aggregate->avg_rating, 2) : null);
        $user->setAttribute('rating_count', $count);

        // Eligibility computed ONCE here (vehicle.photos preloaded). Never in
        // the resource, never in the list.
        $user->setAttribute('admin_can_publish', $this->eligibility->check($user)['can_publish']);
        $user->setAttribute('admin_onboarding_step', $this->eligibility->onboardingStep($user));

        return $user;
    }

    /**
     * The is-or-was-driver scope as a grouped OR clause:
     * (account_type = 'driver' OR EXISTS vehicle OR EXISTS trips-as-driver).
     */
    private function scopeToDrivers(Builder $query): void
    {
        $query->where('account_type', 'driver')
            ->orWhereHas('vehicle')
            ->orWhereHas('trips');
    }

    /**
     * Attach rating_average / rating_count to each driver on the CURRENT page
     * with a single grouped query over the page's ids. Runs after paginate(),
     * so it is pagination-safe and adds exactly one query regardless of page
     * size (no N+1, no correlated subquery).
     *
     * @param  Collection<int, User>  $drivers
     */
    private function attachRatingAggregates(Collection $drivers): void
    {
        $ids = $drivers->pluck('id')->all();

        $ratings = $ids === []
            ? collect()
            : DriverRating::query()
                ->whereIn('driver_user_id', $ids)
                ->groupBy('driver_user_id')
                ->selectRaw('driver_user_id, AVG(rating) as avg_rating, COUNT(*) as cnt')
                ->get()
                ->keyBy('driver_user_id');

        $drivers->each(function (User $driver) use ($ratings): void {
            $row = $ratings->get($driver->id);
            $count = (int) ($row->cnt ?? 0);
            $driver->setAttribute('rating_average', $count > 0 ? round((float) $row->avg_rating, 2) : null);
            $driver->setAttribute('rating_count', $count);
        });
    }

    /**
     * Escape LIKE wildcards using '!' as the escape char so a literal % or _ in
     * the search term matches literally instead of acting as a wildcard.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * "First L." display name for a rater, mirroring PublicDriverProfileService
     * (kept local so the admin slice doesn't depend on that mobile service).
     */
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
