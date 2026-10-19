<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One moderation action performed from within a case (Slice 2). The action is
 * executed by reusing the existing business service; this row records the case
 * linkage + a non-PII snapshot. Append-only ledger.
 */
#[Fillable(['moderation_case_id', 'action', 'target_type', 'target_id', 'performed_by_admin_id', 'metadata'])]
class ModerationCaseAction extends Model
{
    public const ACTION_USER_SUSPENDED = 'user.suspended';

    public const ACTION_TRIP_CANCELLED = 'trip.cancelled';

    public const ACTION_CASE_RESOLVED = 'case.resolved';

    public const ACTION_CASE_DISMISSED = 'case.dismissed';

    public const ACTION_CASE_INVESTIGATING = 'case.investigating';

    public const ACTION_CASE_ASSIGNED = 'case.assigned';

    public const ACTION_CASE_UNASSIGNED = 'case.unassigned';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_id' => 'integer',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<ModerationCase, $this> */
    public function moderationCase(): BelongsTo
    {
        return $this->belongsTo(ModerationCase::class, 'moderation_case_id');
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function performedByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'performed_by_admin_id');
    }
}
