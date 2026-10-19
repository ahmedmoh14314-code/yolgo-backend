<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreTripRequest;
use App\Http\Requests\UpdateTripRequest;
use App\Http\Resources\SeatRequestResource;
use App\Http\Resources\TripResource;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Services\Chat\ChatService;
use App\Services\Trip\TripService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class TripController extends Controller
{
    public function __construct(
        private readonly TripService $tripService,
    ) {}

    public function store(StoreTripRequest $request): JsonResponse
    {
        $trip = $this->tripService->publish(
            $request->user(),
            $request->validated(),
        );

        $trip->load(['driver.vehicle.photos']);

        return TripResource::make($trip)->response()->setStatusCode(201);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $trip = $this->tripService->cancelTrip($request->user(), $id);

        return TripResource::make($trip)->response();
    }

    /**
     * POST /v1/trips/{id}/start — driver starts the trip (in_progress).
     */
    public function start(Request $request, int $id): JsonResponse
    {
        $trip = $this->tripService->start($request->user(), $id);

        return TripResource::make($trip)->response();
    }

    /**
     * POST /v1/trips/{id}/complete — driver marks the trip as completed.
     */
    public function complete(Request $request, int $id): JsonResponse
    {
        $trip = $this->tripService->complete($request->user(), $id);

        return TripResource::make($trip)->response();
    }

    /**
     * PATCH /v1/trips/{id} — driver updates their own trip.
     *
     * Enforces: ownership, trip not cancelled/completed, 4-hour rule,
     * seat-count >= accepted-riders count. All handled in TripService.
     */
    public function update(UpdateTripRequest $request, int $id): JsonResponse
    {
        $trip = $this->tripService->updateTrip(
            $request->user(),
            $id,
            $request->validated(),
        );

        return TripResource::make($trip)->response();
    }

    /**
     * GET /v1/driver/trips — list the driver's own trips.
     *
     * Includes `requests_count` on each item via withCount() so the
     * mobile "My Trips" screen can show how much activity each trip
     * has without N+1 queries. The count is server-side and
     * authorization-safe because the outer where() scopes results to
     * the current user's own trips.
     */
    public function driverTrips(Request $request): AnonymousResourceCollection
    {
        $trips = Trip::where('driver_id', $request->user()->id)
            ->with(['driver.vehicle.photos'])
            ->withCount('seatRequests')
            ->withSum(
                ['seatRequests as accepted_seats_count' => fn ($q) => $q->where('status', SeatRequest::STATUS_ACCEPTED)],
                'seats_count',
            )
            ->orderByDesc('created_at')
            ->paginate(15);

        return TripResource::collection($trips);
    }

    /**
     * GET /v1/trips/{id}/seat-requests — list requests for a specific trip (driver only).
     *
     * Eager-loads the rider and chat summary so SeatRequestResource can
     * render the page without per-item queries. Rider data remains name-only,
     * with no phone or email (see SeatRequestResource). This is authorization-
     * safe because the driver_id check above ensures the user relation
     * is only loaded when the authenticated viewer is the trip owner.
     */
    public function tripSeatRequests(Request $request, int $id): AnonymousResourceCollection
    {
        $trip = Trip::findOrFail($id);

        if ($trip->driver_id !== $request->user()->id) {
            throw new AuthorizationException('Only the trip driver can view requests.');
        }

        $requests = SeatRequest::where('trip_id', $trip->id)
            ->with(['user', 'trip', 'latestMessage'])
            ->withCount(['messages as unread_count' => fn ($query) => $query
                ->where('sender_id', '!=', $request->user()->id)
                ->tap(fn ($live) => ChatService::whereTripIsLive($live))
                ->where(fn ($unread) => $unread
                    ->whereNull('seat_requests.driver_last_read_at')
                    ->orWhereColumn('messages.created_at', '>', 'seat_requests.driver_last_read_at'))])
            ->orderByDesc('created_at')
            ->paginate(20);

        return SeatRequestResource::collection($requests);
    }
}
