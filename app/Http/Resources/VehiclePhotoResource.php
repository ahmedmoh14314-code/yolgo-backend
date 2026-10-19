<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\VehiclePhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property int $id
 * @property string $kind
 * @property string $path
 */
final class VehiclePhotoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var VehiclePhoto $photo */
        $photo = $this->resource;

        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'url' => $photo->url(),
        ];
    }
}
