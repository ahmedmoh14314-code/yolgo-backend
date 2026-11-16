<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Exceptions\StateConflictException;
use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\ModerationCaseAction;
use App\Models\Trip;
use App\Models\User;
use DateTimeInterface;

/**
 * Performs moderation actions from within a case (Slice 2 — the workspace). It
 * REUSES the existing business services (no duplicated logic) and records one
 * `moderation_case_actions` ledger row linking the executed action to the case.
 */
final class ModerationCaseActionService
{
    public function __construct(
        private readonly SuspendUserService $suspend,
        private readonly AdminTripCancelService $adminCancel,
        private readonly AdminAuditLogger $audit,
    ) {}

    /**
     * Suspend the case's subject (which must be a user). The suspension is done
     * by SuspendUserService — role check, token revocation and the audit row all
     * happen there. A case whose subject is not a user is a 409. If the reused
     * service throws (e.g. a moderator attempting a permanent suspension → 403),
     * nothing is recorded here.
     */
    public function suspendSubject(
        AdminUser $actor,
        ModerationCase $case,
        string $reason,
        ?DateTimeInterface $until,
        ?string $note,
        ?string $ip = null,
    ): ModerationCaseAction {
        if ($case->subject_type !== ModerationCase::SUBJECT_USER) {
            throw StateConflictException::because('case_not_about_user', __('admin.errors.case_not_about_user'));
        }

        $user = User::findOrFail($case->subject_id);

        $this->suspend->suspend($actor, $user, $reason, $until, $note, $ip);

        return ModerationCaseAction::create([
            'moderation_case_id' => $case->getKey(),
            'action' => ModerationCaseAction::ACTION_USER_SUSPENDED,
            'target_type' => ModerationCase::SUBJECT_USER,
            'target_id' => $user->getKey(),
            'performed_by_admin_id' => $actor->getKey(),
            'metadata' => array_filter([
                'permanent' => $until === null,
                'until' => $until?->format(DateTimeInterface::ATOM),
            ], static fn ($v): bool => $v !== null),
        ]);
    }

    /**
     * Cancel the case's subject trip — reuses AdminTripCancelService (which
     * reuses TripService's cancellation mechanics), then records the action on
     * the case. A case whose subject is not a trip is a 409.
     */
    public function cancelSubjectTrip(
        AdminUser $actor,
        ModerationCase $case,
        string $reason,
        ?string $ip = null,
    ): ModerationCaseAction {
        if ($case->subject_type !== ModerationCase::SUBJECT_TRIP) {
            throw StateConflictException::because('case_not_about_trip', __('admin.errors.case_not_about_trip'));
        }

        $trip = Trip::findOrFail($case->subject_id);

        $this->adminCancel->cancel($actor, $trip, $reason, $ip);

        return ModerationCaseAction::create([
            'moderation_case_id' => $case->getKey(),
            'action' => ModerationCaseAction::ACTION_TRIP_CANCELLED,
            'target_type' => ModerationCase::SUBJECT_TRIP,
            'target_id' => $trip->getKey(),
            'performed_by_admin_id' => $actor->getKey(),
            'metadata' => array_filter([
                'reason' => $reason,
            ], static fn ($v): bool => $v !== null && $v !== ''),
        ]);
    }

    /**
     * Resolve a case (the moderator acted and is closing it). Sets the status to
     * `resolved` + records the action and an admin audit row.
     */
    public function resolveCase(
        AdminUser $actor,
        ModerationCase $case,
        string $reason,
        ?string $ip = null,
    ): ModerationCaseAction {
        return $this->close(
            $actor,
            $case,
            ModerationCase::STATUS_RESOLVED,
            ModerationCaseAction::ACTION_CASE_RESOLVED,
            $reason,
            $ip,
        );
    }

    /**
     * Dismiss a case (closing without action — e.g. an invalid or insufficient
     * report). Sets the status to `dismissed` + records the action and an admin
     * audit row.
     */
    public function dismissCase(
        AdminUser $actor,
        ModerationCase $case,
        string $reason,
        ?string $ip = null,
    ): ModerationCaseAction {
        return $this->close(
            $actor,
            $case,
            ModerationCase::STATUS_DISMISSED,
            ModerationCaseAction::ACTION_CASE_DISMISSED,
            $reason,
            $ip,
        );
    }

    /**
     * Start reviewing a case — move it from `open` to `investigating` (a moderator
     * is now handling it). Only an open case can transition; anything else is a
     * 409. Records the action + an admin audit row. No reason needed.
     */
    public function markInvestigating(
        AdminUser $actor,
        ModerationCase $case,
        ?string $ip = null,
    ): ModerationCaseAction {
        if ($case->status !== ModerationCase::STATUS_OPEN) {
            throw StateConflictException::because('case_not_open', __('admin.errors.case_review_requires_open'));
        }

        $case->status = ModerationCase::STATUS_INVESTIGATING;
        $case->save();

        $this->audit->record(
            actor: $actor,
            action: ModerationCaseAction::ACTION_CASE_INVESTIGATING,
            targetType: 'moderation_case',
            targetId: (int) $case->getKey(),
            ip: $ip,
        );

        return ModerationCaseAction::create([
            'moderation_case_id' => $case->getKey(),
            'action' => ModerationCaseAction::ACTION_CASE_INVESTIGATING,
            'target_type' => 'moderation_case',
            'target_id' => $case->getKey(),
            'performed_by_admin_id' => $actor->getKey(),
        ]);
    }

    /**
     * Assign the case to an admin (its owner/handler). `assigned_admin_id` is a
     * controlled field (not fillable) — set explicitly. Records the action + audit.
     */
    public function assign(
        AdminUser $actor,
        ModerationCase $case,
        AdminUser $assignee,
        ?string $ip = null,
    ): ModerationCaseAction {
        $case->assigned_admin_id = $assignee->getKey();
        $case->save();

        $this->audit->record(
            actor: $actor,
            action: ModerationCaseAction::ACTION_CASE_ASSIGNED,
            targetType: 'moderation_case',
            targetId: (int) $case->getKey(),
            metadata: ['assignee_id' => $assignee->getKey()],
            ip: $ip,
        );

        return ModerationCaseAction::create([
            'moderation_case_id' => $case->getKey(),
            'action' => ModerationCaseAction::ACTION_CASE_ASSIGNED,
            'target_type' => 'moderation_case',
            'target_id' => $case->getKey(),
            'performed_by_admin_id' => $actor->getKey(),
            'metadata' => ['assignee_id' => $assignee->getKey()],
        ]);
    }

    /**
     * Clear the case's assignment. Records the action + an admin audit row.
     */
    public function unassign(
        AdminUser $actor,
        ModerationCase $case,
        ?string $ip = null,
    ): ModerationCaseAction {
        $case->assigned_admin_id = null;
        $case->save();

        $this->audit->record(
            actor: $actor,
            action: ModerationCaseAction::ACTION_CASE_UNASSIGNED,
            targetType: 'moderation_case',
            targetId: (int) $case->getKey(),
            ip: $ip,
        );

        return ModerationCaseAction::create([
            'moderation_case_id' => $case->getKey(),
            'action' => ModerationCaseAction::ACTION_CASE_UNASSIGNED,
            'target_type' => 'moderation_case',
            'target_id' => $case->getKey(),
            'performed_by_admin_id' => $actor->getKey(),
        ]);
    }

    /**
     * Shared close logic for resolve/dismiss. An already-closed case is a 409.
     * `status` is a controlled field (not fillable) — set explicitly.
     */
    private function close(
        AdminUser $actor,
        ModerationCase $case,
        string $status,
        string $action,
        string $reason,
        ?string $ip,
    ): ModerationCaseAction {
        if (in_array($case->status, [ModerationCase::STATUS_RESOLVED, ModerationCase::STATUS_DISMISSED], true)) {
            throw StateConflictException::because('case_already_closed', __('admin.errors.case_already_closed'));
        }

        $case->status = $status;
        $case->save();

        $this->audit->record(
            actor: $actor,
            action: $action,
            targetType: 'moderation_case',
            targetId: (int) $case->getKey(),
            metadata: ['reason' => $reason],
            ip: $ip,
        );

        return ModerationCaseAction::create([
            'moderation_case_id' => $case->getKey(),
            'action' => $action,
            'target_type' => 'moderation_case',
            'target_id' => $case->getKey(),
            'performed_by_admin_id' => $actor->getKey(),
            'metadata' => ['reason' => $reason],
        ]);
    }
}
