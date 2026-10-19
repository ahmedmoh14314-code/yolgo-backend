<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Chat\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ChatController extends Controller
{
    public function __construct(
        private readonly ChatService $service,
    ) {}

    /**
     * POST /v1/seat-requests/{id}/read
     *
     * Marks the chat thread as read for the calling participant. Idempotent.
     *
     * Auth: auth:sanctum
     * Authz: caller must be the rider OR the trip driver, and the
     *        booking must be accepted (enforced by ChatService).
     *
     * Returns 204 No Content (no body needed — the side effect is the
     * timestamp; the client refetches the unread summary separately).
     */
    public function markRead(Request $request, int $id): Response
    {
        $this->service->markRead($request->user(), $id);

        return response()->noContent();
    }

    /**
     * GET /v1/me/chats/unread-summary
     *
     * Returns the total count of unread messages across accepted bookings
     * for the caller's active account role. Used to drive the role-specific
     * Chats tab badge on mobile.
     */
    public function unreadSummary(Request $request): JsonResponse
    {
        $total = $this->service->unreadSummary($request->user());

        return response()->json([
            'data' => ['total' => $total],
        ]);
    }
}
