<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\ModerationCaseNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One internal note on a moderation case.
 *
 * @mixin ModerationCaseNote
 */
final class AdminCaseNoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->author === null ? null : [
                'id' => $this->author->id,
                'full_name' => $this->author->fullName(),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
