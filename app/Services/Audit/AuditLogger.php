<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\AuditLog;

/**
 * The single writer for the trust-audit trail (`audit_logs`).
 *
 * Call sites pass the same stable `trust.transition.<entity>.<action>` key
 * they used to log, so the key stays greppable and the call reads the same as
 * before. The key decomposes into the `entity_type` + `action` columns; the
 * actor and primary entity id become `user_id` + `entity_id`; everything else
 * goes to `metadata`.
 *
 * Placement is unchanged from the interim `Log::info` lines: callers invoke
 * this AFTER the relevant commit (the one pre-existing exception is
 * account-type switch, which records inside its own transaction — preserved).
 */
final class AuditLogger
{
    private const KEY_PREFIX = 'trust.transition.';

    /**
     * @param  string  $key  e.g. `trust.transition.seat_request.accepted`
     * @param  int  $entityId  the primary entity's id (seat request / trip / user)
     * @param  int|null  $actorId  the user who performed the action
     * @param  array<string, mixed>  $metadata  remaining context (no PII)
     */
    public function record(string $key, int $entityId, ?int $actorId, array $metadata = []): void
    {
        [$entityType, $action] = $this->decompose($key);

        AuditLog::create([
            'user_id' => $actorId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $action,
            'metadata' => $metadata === [] ? null : $metadata,
            'created_at' => now(),
        ]);
    }

    /**
     * Split `trust.transition.<entity_type>.<action>` into its two parts.
     * The entity_type is the segment after the prefix; the action is the
     * remainder (so multi-word actions like `email_verified` stay intact).
     *
     * @return array{0: string, 1: string}
     */
    private function decompose(string $key): array
    {
        $tail = str_starts_with($key, self::KEY_PREFIX)
            ? substr($key, strlen(self::KEY_PREFIX))
            : $key;

        [$entityType, $action] = explode('.', $tail, 2);

        return [$entityType, $action];
    }
}
