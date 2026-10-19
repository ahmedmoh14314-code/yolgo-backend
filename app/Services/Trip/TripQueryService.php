<?php

declare(strict_types=1);

namespace App\Services\Trip;

use App\Models\SeatRequest;
use App\Models\Trip;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * Builds the browse query for published trips. Applies optional filters
 * from the request's query string and returns a paginated result sorted
 * by departure_at ascending (soonest first).
 */
final class TripQueryService
{
    /**
     * @return LengthAwarePaginator<Trip>
     */
    public function list(Request $request): LengthAwarePaginator
    {
        // Rider-facing feed shows only future, REQUESTABLE trips — published
        // with at least one seat free. Full trips (status=full, or a
        // published row whose available_seats has reached 0) are excluded:
        // a rider can't book them, so they only add noise to browse. They
        // remain reachable by direct link / "My Trips" via
        // findForViewer() (which still allows full), and stay in
        // backend/admin/history. in_progress / completed / cancelled are
        // hidden too — riders already on an in-progress trip reach it via
        // the Activity tab (seat-request endpoints), not the public browse.
        //
        // The available_seats > 0 guard is belt-and-suspenders: status flips
        // to `full` the moment the last seat is taken (SeatRequestService),
        // so the two are normally in sync, but filtering on the actual seat
        // count means a published row that ever drifts out of sync still
        // can't surface as a dead, unbookable result.
        $query = Trip::query()
            ->where('status', Trip::STATUS_PUBLISHED)
            ->where('available_seats', '>', 0)
            ->where('departure_at', '>', now())
            ->with(['driver.vehicle.photos'])
            ->withSum(
                ['seatRequests as accepted_seats_count' => fn ($q) => $q->where('status', SeatRequest::STATUS_ACCEPTED)],
                'seats_count',
            );

        // City is the primary search axis (and the leading columns of the
        // ['origin_city','destination_city','departure_at'] composite index),
        // so filtering server-side here keeps search correct across the whole
        // result set instead of only the first page.
        if ($request->filled('origin_city')) {
            $query->where('origin_city', $request->input('origin_city'));
        }

        if ($request->filled('destination_city')) {
            $query->where('destination_city', $request->input('destination_city'));
        }

        if ($request->filled('origin_area')) {
            $query->where('origin_area', $request->input('origin_area'));
        }

        if ($request->filled('destination_area')) {
            $query->where('destination_area', $request->input('destination_area'));
        }

        if ($request->filled('date')) {
            $date = (string) $request->input('date');
            $parts = [];

            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) === 1
                && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                $start = $date.' 00:00:00';
                $end = (new \DateTimeImmutable($start))->modify('+1 day')->format('Y-m-d H:i:s');

                $query->where('departure_at', '>=', $start)
                    ->where('departure_at', '<', $end);
            } else {
                // Keep the pre-existing empty-result behavior for malformed
                // public query strings without putting valid traffic on DATE().
                $query->whereDate('departure_at', $date);
            }
        }

        if ($request->filled('seats')) {
            $query->where('available_seats', '>=', (int) $request->input('seats'));
        }

        return $query
            ->orderBy('departure_at', 'asc')
            ->paginate(15);
    }

    /**
     * Fetch a trip for a specific viewer. Riders see only published /
     * full trips. The trip's own driver sees it in any status so their
     * "My Trips" history (including completed and cancelled) works.
     */
    public function findForViewer(int $id, ?int $viewerId): ?Trip
    {
        $trip = Trip::query()
            ->with(['driver.vehicle.photos'])
            ->withSum(
                ['seatRequests as accepted_seats_count' => fn ($q) => $q->where('status', SeatRequest::STATUS_ACCEPTED)],
                'seats_count',
            )
            ->find($id);

        if ($trip === null) {
            return null;
        }

        // Driver always sees their own trip, any status/time.
        if ($viewerId !== null && $trip->driver_id === $viewerId) {
            return $trip;
        }

        // Everyone else sees only bookable-state trips...
        if (! in_array($trip->status, [Trip::STATUS_PUBLISHED, Trip::STATUS_FULL], true)) {
            return null;
        }

        // ...AND only while the trip is still upcoming. This mirrors the
        // public feed (TripQueryService::list filters `departure_at > now()`)
        // so a stale published/full trip whose departure already passed —
        // even if the expire-stale scheduler hasn't flipped it to `expired`
        // yet — is hidden from riders (404) instead of opening as active.
        if (! $trip->departure_at->isFuture()) {
            return null;
        }

        return $trip;
    }
}
