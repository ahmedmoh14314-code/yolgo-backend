<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreSeatRequestRequest;
use App\Http\Resources\SeatRequestResource;
use App\Models\SeatRequest;
use App\Services\Chat\ChatService;
use App\Services\SeatRequest\SeatRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class SeatRequestController extends Controller
{
    public function __construct(
        private readonly SeatRequestService $service,
    ) {}

    /**
     * GET /v1/seat-requests — list the authenticated rider's own
     * seat requests, paginated, newest first. Each item is returned
     * with a nested `trip` summary (including the trip's driver name)
     * and preloaded chat summary so the mobile client can render a list
     * without per-item queries or a second fetch.
     *
     * Authorization: the where() clause scopes the query to
     * `user_id = auth()->id()`. The rider cannot see other users'
     * requests.
     */
    public function myIndex(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $requests = SeatRequest::where('user_id', $user->id)
            ->with(['trip.driver', 'latestMessage'])
            ->withCount(['messages as unread_count' => fn ($query) => $query
                ->where('sender_id', '!=', $user->id)
                ->tap(fn ($live) => ChatService::whereTripIsLive($live))
                ->where(fn ($unread) => $unread
                    ->whereNull('seat_requests.rider_last_read_at')
                    ->orWhereColumn('messages.created_at', '>', 'seat_requests.rider_last_read_at'))])
            ->orderByDesc('created_at')
            ->paginate(20);

        return SeatRequestResource::collection($requests);
    }

    public function store(StoreSeatRequestRequest $request): JsonResponse
    {
        $seatRequest = $this->service->create(
            $request->user(),
            (int) $request->validated('trip_id'),
            (int) ($request->validated('seats_count') ?? 1),
        );

        return SeatRequestResource::make($seatRequest)->response()->setStatusCode(201);
    }

    public function accept(Request $request, int $id): JsonResponse
    {
        $seatRequest = $this->service->accept($request->user(), $id);

        return SeatRequestResource::make($seatRequest)->response();
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $seatRequest = $this->service->reject($request->user(), $id);

        return SeatRequestResource::make($seatRequest)->response();
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $seatRequest = $this->service->cancel($request->user(), $id);

        return SeatRequestResource::make($seatRequest)->response();
    }
}
