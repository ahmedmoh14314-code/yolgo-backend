<?php

declare(strict_types=1);

namespace App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Http\Requests\Driver\StoreProfilePhotoRequest;
use App\Http\Requests\Driver\StoreVehiclePhotoRequest;
use App\Http\Requests\Driver\UpsertVehicleRequest;
use App\Http\Resources\UserResource;
use App\Http\Resources\VehicleResource;
use App\Services\Driver\DriverProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DriverProfileController extends Controller
{
    public function __construct(
        private readonly DriverProfileService $profileService,
    ) {}

    /**
     * GET /v1/driver/profile — full driver state for the profile screen.
     */
    public function show(Request $request): JsonResponse
    {
        $profile = $this->profileService->profile($request->user());

        return new JsonResponse([
            'data' => [
                'user' => UserResource::make($profile['user']),
                'vehicle' => $profile['vehicle']
                    ? VehicleResource::make($profile['vehicle'])
                    : null,
                'can_publish' => $profile['can_publish'],
                'publish_blockers' => $profile['blockers'],
            ],
        ]);
    }

    /**
     * POST /v1/driver/profile/photo — upload or replace the profile photo.
     */
    public function uploadPhoto(StoreProfilePhotoRequest $request): JsonResponse
    {
        $url = $this->profileService->updateProfilePhoto(
            $request->user(),
            $request->file('photo'),
            $request->input('photo_base64'),
            $request->input('photo_name'),
        );

        return new JsonResponse([
            'data' => ['profile_photo_url' => $url],
        ]);
    }

    /**
     * PUT /v1/driver/vehicle — create or fully replace the user's vehicle.
     */
    public function upsertVehicle(UpsertVehicleRequest $request): JsonResponse
    {
        $vehicle = $this->profileService->upsertVehicle($request->user(), $request->validated());

        return VehicleResource::make($vehicle)->response();
    }

    /**
     * POST /v1/driver/vehicle/photos — add a new vehicle photo.
     *
     * Body (multipart OR base64): kind + (photo | photo_base64 + photo_name).
     * Requires the vehicle to exist first. Returns the refreshed
     * VehicleResource so the mobile client can swap state with the response.
     */
    public function uploadVehiclePhoto(StoreVehiclePhotoRequest $request): JsonResponse
    {
        $vehicle = $this->profileService->addVehiclePhoto(
            $request->user(),
            $request->validated()['kind'],
            $request->file('photo'),
            $request->input('photo_base64'),
            $request->input('photo_name'),
        );

        return VehicleResource::make($vehicle)->response();
    }

    /**
     * DELETE /v1/driver/vehicle/photos/{id} — remove a vehicle photo.
     */
    public function deleteVehiclePhoto(Request $request, int $id): JsonResponse
    {
        $vehicle = $this->profileService->deleteVehiclePhoto($request->user(), $id);

        return VehicleResource::make($vehicle)->response();
    }
}
