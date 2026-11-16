<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Exceptions\StateConflictException;
use App\Models\AdminUser;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Owns the suspend / unsuspend lifecycle for a mobile User. Keeps the
 * controller thin: validates the role-vs-permanence rule, writes the
 * suspension columns and revokes the user's tokens in one transaction, then
 * records exactly one immutable audit row.
 *
 * Roles (locked): a moderator may apply TEMPORARY suspensions only; only a
 * super_admin may apply a PERMANENT one (until = null). Both roles may
 * unsuspend.
 */
final class SuspendUserService
{
    public function __construct(
        private readonly AdminAuditLogger $audit,
    ) {}

    /**
     * Suspend (or re-suspend) a user. A null $until = permanent (super_admin
     * only); a future $until = temporary. Re-suspending an already-suspended
     * user updates the current suspension fields and writes a fresh audit row.
     */
    public function suspend(
        AdminUser $actor,
        User $user,
        string $reason,
        ?DateTimeInterface $until,
        ?string $note,
        ?string $ip = null,
    ): User {
        $isPermanent = $until === null;

        // Locked authorization rule: moderators cannot permanent-suspend.
        if ($isPermanent && ! $actor->isSuperAdmin()) {
            throw new AuthorizationException(__('admin.errors.permanent_suspension_super_admin_only'));
        }

        $wasSuspended = $user->suspended_at !== null;
        $previousUntil = $user->suspended_until?->toIso8601String();

        DB::transaction(function () use ($user, $actor, $reason, $until, $note): void {
            // Suspension columns are NOT fillable — set explicitly.
            $user->forceFill([
                'suspended_at' => Carbon::now(),
                'suspended_until' => $until,
                'suspended_by_admin_id' => $actor->getKey(),
                'suspension_reason' => $reason,
                'suspension_note' => $note,
            ])->save();

            // Kill every live session immediately (next request → 401 → the app
            // re-logs-in → 403 account_suspended). Unsuspend never restores these.
            $user->tokens()->delete();
        });

        // Audit AFTER commit. Metadata carries only safe operational context —
        // never the user's PII.
        $this->audit->record(
            actor: $actor,
            action: 'user.suspended',
            targetType: 'user',
            targetId: (int) $user->getKey(),
            metadata: array_filter([
                'reason' => $reason,
                'permanent' => $isPermanent,
                'until' => $until?->format(DateTimeInterface::ATOM),
                'has_note' => $note !== null && $note !== '',
                're_suspended' => $wasSuspended,
                'previous_until' => $previousUntil,
            ], static fn ($v): bool => $v !== null),
            ip: $ip,
        );

        return $user->refresh();
    }

    /**
     * Lift a suspension. Clears the current-state columns (the durable history
     * stays in admin_audit_logs). Unsuspending a user who is not currently
     * suspended is a 409 state_conflict.
     */
    public function unsuspend(
        AdminUser $actor,
        User $user,
        ?string $reason,
        ?string $ip = null,
    ): User {
        if (! $user->isSuspended()) {
            throw StateConflictException::because('user_not_suspended', __('admin.errors.user_not_suspended'));
        }

        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'suspended_at' => null,
                'suspended_until' => null,
                'suspended_by_admin_id' => null,
                'suspension_reason' => null,
                'suspension_note' => null,
            ])->save();
        });

        $this->audit->record(
            actor: $actor,
            action: 'user.unsuspended',
            targetType: 'user',
            targetId: (int) $user->getKey(),
            metadata: array_filter([
                'reason' => $reason,
            ], static fn ($v): bool => $v !== null && $v !== ''),
            ip: $ip,
        );

        return $user->refresh();
    }
}
