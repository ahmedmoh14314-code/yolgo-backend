<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property int $id
 * @property string $make
 * @property string $model
 * @property string $color
 * @property string|null $plate_number
 * @property int $seat_count
 * @property int|null $year
 * @property string|null $photo_path
 * @property array<int, string>|null $features
 */
final class VehicleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Vehicle $vehicle */
        $vehicle = $this->resource;

        return [
            'id' => $this->id,
            'make' => $this->make,
            'model' => $this->model,
            'color' => $this->color,
            'plate_number' => $this->plate_number,
            'seat_count' => $this->seat_count,
            'year' => $this->year,
            'features' => $this->features ?? [],
            // Photos — multi-photo array. Empty when the driver
            // hasn't uploaded anything. Always present.
            'photos' => VehiclePhotoResource::collection(
                $vehicle->relationLoaded('photos')
                    ? $vehicle->photos
                    : $vehicle->photos()->get()
            ),
            // Legacy single-photo field — retained so older clients
            // that still read `photo_url` keep working during the
            // rollout window. New clients should read `photos[]`.
            'photo_url' => $vehicle->photoUrl(),
        ];
    }
}
