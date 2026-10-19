<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Rating\RateDriverRequest;
use App\Http\Resources\DriverRatingResource;
use App\Http\Resources\PublicDriverProfileResource;
use App\Services\Driver\PublicDriverProfileService;
use App\Services\Rating\RatingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PublicDriverController extends Controller
{
    public function __construct(
        private readonly PublicDriverProfileService $profileService,
        private readonly RatingService $ratingService,
    ) {}

    /**
     * GET /v1/drivers/{id}/profile
     *
     * Requires auth (so we can compute `can_rate` for the caller) but exposes
     * only fields appropriate for any signed-in user — no email, phone, or
     * vehicle plate. See PublicDriverProfileResource.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $profile = $this->profileService->profileFor($request->user(), $id);

        return PublicDriverProfileResource::make(
            $profile['driver'],
            $profile['stats'],
            $profile['rate_context'],
        )->response();
    }

    /**
     * POST /v1/drivers/{id}/ratings
     *
     * Body: { seat_request_id, rating (1..5), comment? }. Eligibility (own
     * accepted booking on a completed trip, not self) is enforced in
     * RatingService::rate. One rating per booking — a repeat call edits it.
     */
    public function rate(RateDriverRequest $request, int $id): JsonResponse
    {
        $rating = $this->ratingService->rate($request->user(), $id, $request->validated());

        return DriverRatingResource::make($rating)->response()->setStatusCode(201);
    }
}
