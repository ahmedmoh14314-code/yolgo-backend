<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminTripIndexRequest;
use App\Http\Resources\Admin\AdminTripDetailResource;
use App\Http\Resources\Admin\AdminTripListResource;
use App\Services\Admin\AdminTripQueryService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only admin TRIP browsing (Phase 2 Trips slice). Thin: all query work
 * lives in AdminTripQueryService, all shaping in the admin trip resources.
 * No mutations — no admin-cancel, no actions of any kind in this slice.
 */
class TripsController extends Controller
{
    public function __construct(
        private readonly AdminTripQueryService $trips,
    ) {}

    public function index(AdminTripIndexRequest $request): AnonymousResourceCollection
    {
        return AdminTripListResource::collection($this->trips->paginate($request));
    }

    public function show(int $id): AdminTripDetailResource
    {
        // detail() findOrFail()s -> the existing 404 not_found envelope.
        return new AdminTripDetailResource($this->trips->detail($id));
    }
}
