<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginRequest;
use App\Http\Resources\Admin\AdminUserResource;
use App\Services\Admin\AdminAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * POST /v1/admin/auth/login — public, throttled by the `admin-auth` limiter.
     *
     * Verifies credentials (timing-safe, no enumeration), then issues a fresh
     * 8-hour token with the `admin` ability. Single-session: any existing
     * tokens for this admin are revoked first (see AdminAuthService). Returns
     * the token, its expiry, and the admin profile.
     */
    public function login(LoginRequest $request, AdminAuthService $service): JsonResponse
    {
        $result = $service->login(
            $request->validated('email'),
            $request->validated('password'),
        );

        // 2FA-enabled admin: password verified, but the session is withheld until
        // the TOTP challenge is completed at /auth/2fa/challenge.
        if ($result['status'] === 'two_factor_required') {
            return new JsonResponse([
                'data' => [
                    'two_factor_required' => true,
                    'challenge_token' => $result['challenge_token'],
                ],
            ]);
        }

        return new JsonResponse([
            'data' => [
                'token' => $result['token'],
                'expires_at' => $result['expires_at'],
                'admin' => AdminUserResource::make($result['admin']),
            ],
        ]);
    }

    /**
     * POST /v1/admin/auth/logout — revokes the current admin token server-side.
     */
    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        // Clear the cached guard user so a follow-up call in the same test
        // (shared application container) doesn't still see the authenticated
        // admin. A no-op in production (fresh container per request).
        Auth::guard('admin')->forgetUser();

        return response()->noContent();
    }

    /**
     * GET /v1/admin/me — the authenticated admin (resolved by the `admin` guard).
     */
    public function me(Request $request): AdminUserResource
    {
        return new AdminUserResource($request->user());
    }
}
