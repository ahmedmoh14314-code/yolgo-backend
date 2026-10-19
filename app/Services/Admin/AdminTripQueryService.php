<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Http\Requests\Admin\AdminTripIndexRequest;
use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Builds the admin TRIP list + detail read models (read-only, Trust & Safety
 * investigation view). Trips are a real first-class table, so — unlike the
 * driver slice — there is no "is-or-was" scoping: every trip is visible.
 *
 * Domain facts that shape the seat maths (verified in the seat-request flow):
 *  - trips.available_seats is the REMAINING seat count (decremented on accept,
 *    restored on cancel) — NOT the total. There is no stored total column, so
 *    total = available_seats + accepted seats.
 *  - accepted seats = SUM(seat_requests.seats_count) WHERE status=accepted.
 *  - a trip has NO vehicle foreign key; any vehicle exposed is the driver's
 *    CURRENT vehicle, not a per-trip snapshot.
 *
 * Perf contract (no N+1, pagination-safe):
 *  - List: one page query + eager driver.vehicle + framework withCount/withSum
 *    over the single seatRequests relation (the paginator COUNT(*) wrapper
 *    handles these natively — the mobile TripQueryService relies on the same).
 *    No correlated addSelect, no post-pagination pass.
 *  - Detail: findOrFail (+ eager driver.vehicle.photos) + one bounded
 *    seat-request query (capped) + one grouped status/seats query (authoritative
 *    totals) + one count-only chat query. All bounded; ~5 queries total.
 */
final class AdminTripQueryService
{
    private const PAGE_SIZE = 15;

    /** Cap on the seat-request sample returned on detail (bounded history). */
    private const SEAT_REQUEST_LIMIT = 50;

    /** Whitelisted sort param => [column, direction]. No aggregate sorting. */
    private const SORTS = [
        'departure_at' => ['departure_at', 'asc'],
        '-departure_at' => ['departure_at', 'desc'],
        'created_at' => ['created_at', 'asc'],
        '-created_at' => ['created_at', 'desc'],
        'id' => ['id', 'asc'],
        '-id' => ['id', 'desc'],
    ];

    /** Every seat-request status, so the breakdown always carries all keys. */
    private const SEAT_REQUEST_STATUSES = [
        SeatRequest::STATUS_PENDING,
        SeatRequest::STATUS_ACCEPTED,
        SeatRequest::STATUS_REJECTED,
        SeatRequest::STATUS_CANCELLED,
    ];

    public function paginate(AdminTripIndexRequest $request): LengthAwarePaginator
    {
        $query = Trip::query()
            // Driver summary + the driver's CURRENT vehicle (light: no photos on
            // the list). One eager-load for the whole page.
            ->with(['driver.vehicle'])
            // All aggregates are over the single seatRequests relation, so
            // withCount/withSum are pagination COUNT(*)-wrapper safe.
            ->withCount([
                'seatRequests as requests_count',
                'seatRequests as accepted_requests_count' => fn ($q) => $q->where('status', SeatRequest::STATUS_ACCEPTED),
            ])
            ->withSum(
                ['seatRequests as accepted_seats_count' => fn ($q) => $q->where('status', SeatRequest::STATUS_ACCEPTED)],
                'seats_count',
            );

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('driver_id')) {
            $query->where('driver_id', (int) $request->input('driver_id'));
        }

        if ($request->filled('origin_city')) {
            $query->where('origin_city', $request->input('origin_city'));
        }

        if ($request->filled('destination_city')) {
            $query->where('destination_city', $request->input('destination_city'));
        }

        if ($request->has('is_women_only') && $request->input('is_women_only') !== null) {
            $query->where('is_women_only', $request->boolean('is_women_only'));
        }

        if ($request->filled('departure_from')) {
            $query->whereDate('departure_at', '>=', $request->date('departure_from'));
        }
        if ($request->filled('departure_to')) {
            $query->whereDate('departure_at', '<=', $request->date('departure_to'));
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
     * Load one trip fully shaped for the detail endpoint. findOrFail() lets the
     * existing 404 not_found envelope handle a missing id. Every relation /
     * aggregate is bounded and gathered here so the resource never queries.
     */
    public function detail(int $id): Trip
    {
        $trip = Trip::with(['driver.vehicle.photos'])->findOrFail($id);

        // Authoritative status breakdown + accepted-seat total in ONE grouped
        // query (unbounded-safe — counts, not rows). Normalised so every
        // seat-request status key is present (0 default).
        $rows = SeatRequest::where('trip_id', $id)
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) as cnt, SUM(seats_count) as seats')
            ->get();

        $breakdown = array_fill_keys(self::SEAT_REQUEST_STATUSES, 0);
        $total = 0;
        $acceptedSeats = 0;
        foreach ($rows as $row) {
            $breakdown[$row->status] = (int) $row->cnt;
            $total += (int) $row->cnt;
            if ($row->status === SeatRequest::STATUS_ACCEPTED) {
                $acceptedSeats = (int) $row->seats;
            }
        }

        $trip->setAttribute('seat_request_status_breakdown', $breakdown);
        $trip->setAttribute('seat_requests_total', $total);
        $trip->setAttribute('seat_requests_truncated', $total > self::SEAT_REQUEST_LIMIT);
        $trip->setAttribute('accepted_seats_total', $acceptedSeats);

        // Bounded seat-request sample (newest first), rider identity preloaded.
        // The `user:` column list is the only PII surface and never includes
        // anything beyond id/name/phone.
        $trip->setRelation(
            'boundedSeatRequests',
            $trip->seatRequests()
                ->with('user:id,first_name,last_name,phone')
                ->orderByDesc('id')
                ->limit(self::SEAT_REQUEST_LIMIT)
                ->get(),
        );

        // Chat existence/count ONLY — count through the seat_request relation so
        // Message.body is never selected or loaded. No bodies, ever.
        $messageCount = Message::whereHas('seatRequest', fn ($q) => $q->where('trip_id', $id))->count();
        $trip->setAttribute('chat_message_count', $messageCount);
        $trip->setAttribute('chat_has_messages', $messageCount > 0);

        return $trip;
    }
}
