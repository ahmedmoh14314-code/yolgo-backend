<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Auth\RegisterDeviceRequest;
use App\Http\Requests\Auth\UnregisterDeviceRequest;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Device-token registry for push notifications.
 *
 * One row per FCM registration on a device. The mobile client calls
 * the register endpoint right after sign-in (and on token refresh
 * via FCM's onTokenRefresh listener). On sign-out the client posts
 * the current token to the unregister endpoint so subsequent pushes
 * for the previous user don't reach this device.
 */
final class DeviceTokenController extends Controller
{
    /**
     * POST /v1/me/devices
     *
     * Registers (or refreshes) a device token for the authenticated
     * user. Idempotent — re-posting the same token bumps last_seen_at.
     * If a different user previously claimed this token (e.g. shared
     * device), ownership transfers to the current caller.
     */
    public function register(RegisterDeviceRequest $request): JsonResponse
    {
        $deviceToken = DeviceToken::query()->updateOrCreate(
            ['token' => $request->string('token')->toString()],
            [
                'user_id' => $request->user()->id,
                'platform' => $request->string('platform')->toString(),
                'app_version' => $request->input('app_version'),
                'last_seen_at' => now(),
            ],
        );

        return new JsonResponse([
            'data' => [
                'id' => $deviceToken->id,
                'platform' => $deviceToken->platform,
                'last_seen_at' => $deviceToken->last_seen_at?->toISOString(),
            ],
        ], $deviceToken->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * DELETE /v1/me/devices
     *
     * Body: { token }
     *
     * Removes the caller's registration of `token`. Returns 204 even
     * if the token wasn't registered (idempotent — a stale logout
     * request shouldn't surface as an error). Only the owning user
     * can delete their own token; we silently ignore tokens owned by
     * other users to avoid leaking which tokens exist.
     */
    public function unregister(UnregisterDeviceRequest $request): Response
    {
        DeviceToken::query()
            ->where('token', $request->string('token')->toString())
            ->where('user_id', $request->user()->id)
            ->delete();

        return new Response(null, 204);
    }
}
