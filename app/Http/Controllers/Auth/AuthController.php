<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Exceptions\AccountSuspendedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangeEmailRequest;
use App\Http\Requests\Auth\GoogleAuthRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\SwitchAccountTypeRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AccountTypeSwitchService;
use App\Services\Auth\AuthService;
use App\Services\Auth\GoogleAuthService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

final class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->authService->register($request->validated());
        $token = $user->createToken('mobile')->plainTextToken;

        return new JsonResponse([
            'data' => [
                'token' => $token,
                'user' => UserResource::make($user),
            ],
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->authService->verifyCredentials(
            $request->validated('email'),
            $request->validated('password'),
        );

        if ($user === null) {
            throw new AuthenticationException;
        }

        // Suspension gate — AFTER credentials verify (so it can't enumerate
        // accounts), BEFORE a token is issued. Generic 403; no reason leaked.
        if ($user->isSuspended()) {
            throw new AccountSuspendedException;
        }

        $token = $user->createToken('mobile')->plainTextToken;

        return new JsonResponse([
            'data' => [
                'token' => $token,
                'user' => UserResource::make($user),
            ],
        ], 200);
    }

    /**
     * POST /v1/auth/google — Google Sign-In.
     *
     * Verifies the Google ID token server-side, then finds/links/creates the
     * app user (new users are always riders) and returns the SAME auth
     * response shape + Sanctum token as login/register. Token verification
     * lives in GoogleAuthService — never in the controller.
     */
    public function google(GoogleAuthRequest $request, GoogleAuthService $service): JsonResponse
    {
        $user = $service->authenticate($request->validated('id_token'));

        // Same suspension gate as password login — block before issuing a token.
        if ($user->isSuspended()) {
            throw new AccountSuspendedException;
        }

        $token = $user->createToken('mobile')->plainTextToken;

        return new JsonResponse([
            'data' => [
                'token' => $token,
                'user' => UserResource::make($user),
            ],
        ], 200);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        // Clear the in-memory auth guard state. In production this is a
        // no-op (each request already gets fresh container state), but in
        // tests the application container is shared across HTTP calls, so
        // without this the next call within the same test would still see
        // the cached authenticated user.
        Auth::guard('sanctum')->forgetUser();

        return response()->noContent();
    }

    public function me(Request $request): JsonResponse
    {
        return UserResource::make($request->user())->response();
    }

    /**
     * PATCH /v1/auth/me — update profile fields (name, phone, email).
     *
     * Email changes are delegated to the SAME authoritative path as
     * PATCH /v1/auth/me/email (AuthService::changeUnverifiedEmail): an
     * unverified address is replaced and a fresh verification link is sent,
     * while a verified user is rejected with 409 state_conflict — you can no
     * longer silently un-verify an account here. The email change runs first
     * so a rejection aborts the whole request atomically (name/phone are not
     * persisted). Phone changes still reset phone_verified_at.
     */
    public function updateMe(UpdateProfileRequest $request): JsonResponse
    {
        $result = $this->authService->updateProfile(
            $request->user(),
            $request->validated(),
        );

        return new JsonResponse([
            'data' => [
                'user' => UserResource::make($result['user']),
                'email_changed' => $result['email_changed'],
            ],
        ]);
    }

    /**
     * PATCH /v1/auth/me/email — pre-verification email change.
     *
     * Replaces the user's email address and immediately sends a fresh
     * verification link to the new address. Only allowed while the
     * current email is still unverified — post-verification changes
     * are out of scope for MVP and require the pending-email flow.
     */
    public function changeEmail(ChangeEmailRequest $request): JsonResponse
    {
        $user = $this->authService->changeUnverifiedEmail(
            $request->user(),
            $request->validated('email'),
        );

        return UserResource::make($user)->response();
    }

    /**
     * PATCH /v1/auth/me/account-type — switch rider <-> driver.
     *
     * The body carries the TARGET type ({ "account_type": "driver" }).
     * The switch is transactional and never deletes vehicle/photo/trip
     * data; see AccountTypeSwitchService. Returns the updated UserResource
     * (same shape as /me) so the mobile app re-routes off the fresh
     * account_type, driver_onboarding_step, and can_publish.
     */
    public function switchAccountType(SwitchAccountTypeRequest $request, AccountTypeSwitchService $service): JsonResponse
    {
        $user = $service->switch(
            $request->user(),
            $request->validated('account_type'),
        );

        return UserResource::make($user)->response();
    }
}
