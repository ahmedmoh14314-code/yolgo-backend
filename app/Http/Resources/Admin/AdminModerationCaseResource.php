<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\ModerationCase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A single moderation case (the open-case response). Full untruncated summary;
 * the subject is referenced by its stable alias + id (resolved on the detail
 * endpoint in a later slice).
 *
 * @mixin ModerationCase
 */
final class AdminModerationCaseResource extends JsonResource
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
            'summary' => $this->summary,
            'opened_by' => $this->openedByAdmin === null ? null : [
                'id' => $this->openedByAdmin->id,
                'full_name' => $this->openedByAdmin->fullName(),
            ],
            'assigned_to' => $this->assignedAdmin === null ? null : [
                'id' => $this->assignedAdmin->id,
                'full_name' => $this->assignedAdmin->fullName(),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            // The case workspace ledger (Slice 2) — present on the detail
            // endpoint; omitted from the create response (no actions yet).
            'actions' => AdminModerationCaseActionResource::collection($this->whenLoaded('actions')),
            'notes' => AdminCaseNoteResource::collection($this->whenLoaded('notes')),
            'reports' => AdminReportResource::collection($this->whenLoaded('reports')),
        ];
    }
}
