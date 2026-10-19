<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SuspendUserRequest;
use App\Http\Requests\Admin\UnsuspendUserRequest;
use App\Models\AdminUser;
use App\Models\User;
use App\Services\Admin\SuspendUserService;
use Illuminate\Http\JsonResponse;

/**
 * Admin enforcement: suspend / unsuspend a mobile user (Phase 3, first slice).
 * Thin — all rules + token revocation + audit live in SuspendUserService.
 * Both routes sit in the auth:admin + abilities:admin + throttle:admin group.
 */
class UserSuspensionController extends Controller
{
    public function __construct(
        private readonly SuspendUserService $service,
    ) {}

    public function suspend(SuspendUserRequest $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $user = $this->service->suspend(
            actor: $actor,
            user: $user,
            reason: (string) $request->validated('reason'),
            until: $request->date('until'),
            note: $request->validated('note'),
            ip: $request->ip(),
        );

        return $this->stateResponse($user);
    }

    public function unsuspend(UnsuspendUserRequest $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $user = $this->service->unsuspend(
            actor: $actor,
            user: $user,
            reason: $request->validated('reason'),
            ip: $request->ip(),
        );

        return $this->stateResponse($user);
    }

    /**
     * Minimal suspension-state confirmation. The admin UI invalidates and
     * re-fetches the full user detail; this just reflects the new state.
     */
    private function stateResponse(User $user): JsonResponse
    {
        return new JsonResponse([
            'data' => [
                'id' => $user->id,
                'is_suspended' => $user->isSuspended(),
                'suspended_at' => $user->suspended_at?->toIso8601String(),
                'suspended_until' => $user->suspended_until?->toIso8601String(),
            ],
        ]);
    }
}
