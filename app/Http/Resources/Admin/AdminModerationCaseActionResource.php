<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\ModerationCaseAction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One moderation-case action (ledger row). The acting admin is exposed for
 * accountability; no PII beyond the admin's name.
 *
 * @mixin ModerationCaseAction
 */
final class AdminModerationCaseActionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'target_type' => $this->target_type,
            'target_id' => (int) $this->target_id,
            'performed_by' => $this->performedByAdmin === null ? null : [
                'id' => $this->performedByAdmin->id,
                'full_name' => $this->performedByAdmin->fullName(),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
