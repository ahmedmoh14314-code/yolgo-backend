<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminRequest;
use App\Http\Requests\Admin\UpdateAdminRequest;
use App\Http\Resources\Admin\AdminAccountResource;
use App\Models\AdminUser;
use App\Services\Admin\AdminManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Super_admin-only admin-account management (list / create / role+active
 * update / force-logout). The whole controller sits behind
 * `admin.role:super_admin` in routes/admin.php, so a moderator gets 403 on
 * every action. Thin — all rules + audit live in AdminManagementService.
 */
class AdminsController extends Controller
{
    public function __construct(
        private readonly AdminManagementService $service,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        return AdminAccountResource::collection($this->service->paginate());
    }

    public function store(StoreAdminRequest $request): JsonResponse
    {
        /** @var AdminUser $actor */
        $actor = $request->user();

        $admin = $this->service->create($actor, $request->validated(), $request->ip());

        return (new AdminAccountResource($admin))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAdminRequest $request, int $id): AdminAccountResource
    {
        $target = AdminUser::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        return new AdminAccountResource(
            $this->service->update($actor, $target, $request->validated(), $request->ip()),
        );
    }

    public function forceLogout(Request $request, int $id): JsonResponse
    {
        $target = AdminUser::findOrFail($id);
        /** @var AdminUser $actor */
        $actor = $request->user();

        $this->service->forceLogout($actor, $target, $request->ip());

        return new JsonResponse(['data' => ['id' => $target->id, 'tokens_revoked' => true]]);
    }
}
