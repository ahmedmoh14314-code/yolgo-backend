<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DriverRating;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property int $id
 * @property int $rating
 * @property string|null $comment
 */
final class DriverRatingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DriverRating $rating */
        $rating = $this->resource;

        return [
            'id' => $rating->id,
            'rating' => $rating->rating,
            'comment' => $rating->comment,
            'created_at' => $rating->created_at->toIso8601String(),
        ];
    }
}
