<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class NotificationController extends Controller
{
    /**
     * GET /v1/notifications — paginated list, newest first.
     * Adds an `unread_count` to the pagination meta so the mobile app
     * can badge the bell without a second round-trip.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $notifications = $user
            ->notifications()
            ->orderByDesc('created_at')
            ->paginate(20);

        $collection = NotificationResource::collection($notifications)
            ->response()
            ->getData(true);

        $collection['meta']['unread_count'] = (int) $user
            ->unreadNotifications()
            ->count();

        return new JsonResponse($collection);
    }

    /**
     * GET /v1/notifications/unread-count — lightweight polling endpoint
     * for the bell badge.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        return new JsonResponse([
            'data' => [
                'unread_count' => (int) $request->user()
                    ->unreadNotifications()
                    ->count(),
            ],
        ]);
    }

    /**
     * POST /v1/notifications/{id}/read — mark one notification as read.
     */
    public function markRead(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()
            ->notifications()
            ->where('id', $id)
            ->first();

        if ($notification === null) {
            abort(404);
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return new JsonResponse([
            'data' => NotificationResource::make($notification->fresh()),
        ]);
    }

    /**
     * POST /v1/notifications/read-all — mark every unread notification
     * as read in one shot.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update([
            'read_at' => now(),
        ]);

        return new JsonResponse([
            'data' => ['unread_count' => 0],
        ]);
    }

    /**
     * DELETE /v1/notifications — clear notification rows for the
     * authenticated user. Hard delete is intentional: the underlying
     * domain events (messages, seat_requests, trips) live on separate
     * tables — clearing notifications never touches them. The chat
     * unread badge is computed off `messages` + `seat_requests.*_last_read_at`
     * and is unaffected.
     *
     * Scope:
     *   - Always scoped to the caller's notifications via
     *     $user->notifications() — cannot reach another user's rows.
     *   - Optional `?type=` query param targets a single user-facing
     *     kind (e.g. `?type=new_message`). When omitted, ALL of the
     *     caller's notifications are cleared.
     *
     * Returns 204 No Content.
     */
    public function destroy(Request $request): Response
    {
        $type = $request->query('type');

        $query = $request->user()->notifications();

        if (is_string($type) && $type !== '') {
            // `data` is a JSON-encoded text column. Filter on the
            // user-facing kind under data.type — same key the mobile
            // resource exposes as `type`.
            $query->whereJsonContains('data->type', $type);
        }

        $query->delete();

        return response()->noContent();
    }

    /**
     * DELETE /v1/notifications/{id} — dismiss a single notification row
     * for the authenticated user. Powers swipe-to-dismiss in the mobile
     * inbox. Same scope guarantees as destroy(): never reaches another
     * user's rows. Returns 204 even when the row doesn't exist (already
     * cleared) so swipe is idempotent against stale UI state.
     */
    public function destroyOne(Request $request, string $id): Response
    {
        $request->user()
            ->notifications()
            ->where('id', $id)
            ->delete();

        return response()->noContent();
    }
}
