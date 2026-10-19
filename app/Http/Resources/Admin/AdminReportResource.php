<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One report attached to a moderation case — the producer record (who reported
 * the subject, and why). Read-only admin view.
 *
 * @mixin Report
 */
final class AdminReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source, // user | system
            'reporter' => $this->reporter === null ? null : [
                'id' => $this->reporter->id,
                'full_name' => trim($this->reporter->first_name.' '.$this->reporter->last_name),
            ],
            'category' => $this->category,
            'reason' => $this->reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
