<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\TripResource;
use App\Services\Trip\TripQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class TripBrowseController extends Controller
{
    public function __construct(
        private readonly TripQueryService $queryService,
    ) {}

    /**
     * GET /v1/trips — public listing of published trips.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $trips = $this->queryService->list($request);

        return TripResource::collection($trips);
    }

    /**
     * GET /v1/trips/{id} — trip detail.
     *
     * Public visibility: published / full only. In-progress, cancelled,
     * and completed trips are hidden from riders. The trip's own driver
     * can view it in any status so their "My Trips" history works.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        // Route is public (guest-accessible), so $request->user() won't
        // resolve via route middleware. Ask the sanctum guard directly
        // so a logged-in driver viewing their own past trip is recognised.
        $viewer = Auth::guard('sanctum')->user();
        $trip = $this->queryService->findForViewer($id, $viewer?->id);

        if ($trip === null) {
            throw new NotFoundHttpException;
        }

        return TripResource::make($trip)->response();
    }
}
