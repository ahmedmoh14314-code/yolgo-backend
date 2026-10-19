<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Http\Requests\Admin\AdminUserIndexRequest;
use App\Models\DriverRating;
use App\Models\User;
use App\Services\Driver\DriverEligibilityService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Builds the admin user list + detail read models. All filtering/query work
 * lives here (the controller stays thin and the resources only format).
 *
 * IMPORTANT (perf): the LIST never calls DriverEligibilityService (it fires 2
 * queries per user — that's why the mobile UserResource is unsuitable for an
 * admin list). Only detail() calls it, once, for a single user.
 */
final class AdminUserQueryService
{
    private const PAGE_SIZE = 15;

    private const RECENT_LIMIT = 10;

    /** Whitelisted sort param => [column, direction]. Derived full_name excluded. */
    private const SORTS = [
        'created_at' => ['created_at', 'asc'],
        '-created_at' => ['created_at', 'desc'],
        'id' => ['id', 'asc'],
        '-id' => ['id', 'desc'],
    ];

    public function __construct(
        private readonly DriverEligibilityService $eligibility,
    ) {}

    public function paginate(AdminUserIndexRequest $request): LengthAwarePaginator
    {
        // Light list: counts via withCount (single extra query), no eligibility.
        $query = User::query()->withCount(['trips', 'seatRequests']);

        if ($request->filled('q')) {
            $pattern = '%'.$this->escapeLike((string) $request->input('q')).'%';
            $query->where(function ($group) use ($pattern): void {
                foreach (['first_name', 'last_name', 'email', 'phone'] as $column) {
                    // ESCAPE '!' is honoured by both MySQL (prod) and SQLite
                    // (tests), so a literal % or _ in the term can't act as a
                    // wildcard. LIKE is case-insensitive (ci collation / SQLite).
                    $group->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }

        if ($request->filled('account_type')) {
            $query->where('account_type', $request->input('account_type'));
        }

        if ($request->has('email_verified') && $request->input('email_verified') !== null) {
            $request->boolean('email_verified')
                ? $query->whereNotNull('email_verified_at')
                : $query->whereNull('email_verified_at');
        }

        if ($request->has('suspended') && $request->input('suspended') !== null) {
            // "Currently suspended" mirrors User::isSuspended() in SQL: a
            // suspended_at is set AND the suspension is permanent or still
            // future. suspended=0 is the exact complement.
            $activeSuspension = function ($w): void {
                $w->whereNotNull('suspended_at')
                    ->where(function ($u): void {
                        $u->whereNull('suspended_until')->orWhere('suspended_until', '>', now());
                    });
            };
            $request->boolean('suspended')
                ? $query->where($activeSuspension)
                : $query->whereNot($activeSuspension);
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

        return $query->paginate(self::PAGE_SIZE);
    }

    /**
     * Load one user fully shaped for the detail endpoint. findOrFail() lets the
     * existing 404 envelope handle a missing id. Every relation/aggregate is
     * bounded and gathered here so the resource never triggers a query.
     */
    public function detail(int $id): User
    {
        $user = User::with(['vehicle.photos', 'suspendedByAdmin'])->findOrFail($id);

        $user->setRelation(
            'recentTripsAsDriver',
            $user->trips()->latest('departure_at')->limit(self::RECENT_LIMIT)->get(),
        );
        $user->setRelation(
            'recentBookingsAsRider',
            $user->seatRequests()
                ->with('trip:id,origin_city,origin_area,destination_city,destination_area,status')
                ->latest()
                ->limit(self::RECENT_LIMIT)
                ->get(),
        );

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
     * Escape LIKE wildcards using '!' as the escape char so a literal % or _ in
     * the search term matches literally instead of acting as a wildcard.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
