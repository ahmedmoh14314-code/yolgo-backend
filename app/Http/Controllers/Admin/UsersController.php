<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminUserIndexRequest;
use App\Http\Resources\Admin\AdminUserDetailResource;
use App\Http\Resources\Admin\AdminUserListResource;
use App\Services\Admin\AdminUserQueryService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only admin user browsing (Slice 1A). Thin: all query work lives in
 * AdminUserQueryService, shaping in the admin resources.
 */
class UsersController extends Controller
{
    public function __construct(
        private readonly AdminUserQueryService $users,
    ) {}

    public function index(AdminUserIndexRequest $request): AnonymousResourceCollection
    {
        return AdminUserListResource::collection($this->users->paginate($request));
    }

    public function show(int $id): AdminUserDetailResource
    {
        // detail() findOrFail()s -> the existing 404 not_found envelope.
        return new AdminUserDetailResource($this->users->detail($id));
    }
}
