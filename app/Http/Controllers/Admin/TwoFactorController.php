<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TwoFactorCodeRequest;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\AdminUser;
use App\Services\Admin\AdminAuthService;
use App\Services\Admin\AdminTwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Admin TOTP two-factor endpoints. Enrol/confirm/disable run as the
 * authenticated admin (normal `admin` token); the login challenge runs with the
 * short-lived `2fa-challenge` token issued by AuthController@login; reset is
 * super_admin-only. All rules + audit live in AdminTwoFactorService.
 */
class TwoFactorController extends Controller
{
    public function __construct(
        private readonly AdminTwoFactorService $twoFactor,
        private readonly AdminAuthService $auth,
    ) {}

    /** POST /auth/2fa/setup — generate a pending secret + provisioning QR. */
    public function setup(Request $request): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();

        return new JsonResponse(['data' => $this->twoFactor->beginSetup($admin)]);
    }

    /** POST /auth/2fa/confirm — verify a code and turn 2FA on. */
    public function confirm(TwoFactorCodeRequest $request): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();

        $this->twoFactor->confirm($admin, (string) $request->validated('code'), $request->ip());

        return new JsonResponse(['data' => ['two_factor_enabled' => true]]);
    }

    /** POST /auth/2fa/disable — self-disable (requires a valid current code). */
    public function disable(TwoFactorCodeRequest $request): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();

        $this->twoFactor->disable($admin, (string) $request->validated('code'), $request->ip());

        return new JsonResponse(['data' => ['two_factor_enabled' => false]]);
    }

    /**
     * POST /auth/2fa/challenge — complete a 2FA login. The admin is resolved from
     * the `2fa-challenge` token; a valid code issues the real 8-hour session.
     */
    public function challenge(TwoFactorCodeRequest $request): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user();

        if (! $this->twoFactor->verify($admin, (string) $request->validated('code'))) {
            throw ValidationException::withMessages(['code' => __('admin.two_factor.invalid_code')]);
        }

        $session = $this->auth->issueSession($admin);

        return new JsonResponse([
            'data' => [
                'token' => $session['token'],
                'expires_at' => $session['expires_at'],
                'admin' => AdminUserResource::make($session['admin']),
            ],
        ]);
    }

    /** POST /admin/2fa/reset/{id} — super_admin recovery: reset a target's 2FA. */
    public function reset(Request $request, int $id): JsonResponse
    {
        $target = AdminUser::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $this->twoFactor->reset($actor, $target, $request->ip());

        return new JsonResponse(['data' => ['id' => $target->id, 'two_factor_enabled' => false]]);
    }
}
