<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\AdminUser;

/**
 * The single writer for the admin-action audit trail (`admin_audit_logs`).
 *
 * Every state-changing admin action calls this AFTER it commits, recording who
 * (the AdminUser), what (`<target>.<action>` namespace), against which entity,
 * with optional non-PII context + the originating IP. Mirrors the trust-side
 * App\Services\Audit\AuditLogger; kept separate because the actor lives in a
 * different table.
 */
final class AdminAuditLogger
{
    /**
     * @param  string  $action  dotted namespace, e.g. `user.suspended`
     * @param  string  $targetType  'user' | 'trip' | 'report' | 'admin' ...
     * @param  int  $targetId  the affected entity's id
     * @param  array<string, mixed>  $metadata  reason / before-after (no PII)
     */
    public function record(
        AdminUser $actor,
        string $action,
        string $targetType,
        int $targetId,
        array $metadata = [],
        ?string $ip = null,
    ): void {
        AdminAuditLog::create([
            'admin_id' => $actor->getKey(),
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => $ip,
            'created_at' => now(),
        ]);
    }
}
