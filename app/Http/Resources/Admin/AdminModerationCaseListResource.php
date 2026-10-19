<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\ModerationCase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Light moderation-case row for the queue. `subject_type` is the stable alias
 * (user|trip), never an Eloquent class name; the subject entity itself is loaded
 * only on the detail endpoint (Slice 2). `summary` is truncated for the list.
 *
 * @mixin ModerationCase
 */
final class AdminModerationCaseListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'category' => $this->category,
            'source' => $this->source,
            'subject_type' => $this->subject_type,
            'subject_id' => (int) $this->subject_id,
            'summary' => Str::limit((string) $this->summary, 140),
            'opened_by' => $this->openedByAdmin === null ? null : [
                'id' => $this->openedByAdmin->id,
                'full_name' => $this->openedByAdmin->fullName(),
            ],
            'assigned_to' => $this->assignedAdmin === null ? null : [
                'id' => $this->assignedAdmin->id,
                'full_name' => $this->assignedAdmin->fullName(),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
