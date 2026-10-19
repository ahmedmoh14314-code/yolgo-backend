<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminDriverIndexRequest;
use App\Http\Resources\Admin\AdminDriverDetailResource;
use App\Http\Resources\Admin\AdminDriverListResource;
use App\Services\Admin\AdminDriverQueryService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only admin DRIVER browsing (Phase 2 Drivers slice). A driver-scoped view
 * of users — see AdminDriverQueryService for the is-or-was-driver rule. Thin:
 * all query work lives in the service, shaping in the admin resources.
 */
class DriversController extends Controller
{
    public function __construct(
        private readonly AdminDriverQueryService $drivers,
    ) {}

    public function index(AdminDriverIndexRequest $request): AnonymousResourceCollection
    {
        return AdminDriverListResource::collection($this->drivers->paginate($request));
    }

    public function show(int $id): AdminDriverDetailResource
    {
        // detail() findOrFail()s + 404s a pure rider -> the 404 not_found envelope.
        return new AdminDriverDetailResource($this->drivers->detail($id));
    }
}
