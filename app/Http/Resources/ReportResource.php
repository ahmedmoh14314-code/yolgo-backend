<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Write-acknowledgement for a filed report. The reporter doesn't need the case
 * it attached to (that's the moderators' view) — only confirmation it landed.
 *
 * @mixin Report
 */
class ReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => 'received',
            'created_at' => optional($this->created_at)->toISOString(),
        ];
    }
}
