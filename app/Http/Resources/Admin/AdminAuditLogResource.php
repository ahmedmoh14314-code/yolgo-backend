<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\AdminAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shapes one immutable admin_audit_logs row for the read-only audit viewer.
 * `metadata` is passed through as-is (it is already non-PII by the writer's
 * policy); the client renders it without assuming a fixed shape.
 *
 * @mixin AdminAuditLog
 */
final class AdminAuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AdminAuditLog $log */
        $log = $this->resource;

        return [
            'id' => $log->id,
            'admin' => $log->admin
                ? ['id' => $log->admin->id, 'full_name' => $log->admin->fullName()]
                : null,
            'action' => $log->action,
            'target_type' => $log->target_type,
            'target_id' => (int) $log->target_id,
            'metadata' => $log->metadata,
            'ip_address' => $log->ip_address,
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }
}
