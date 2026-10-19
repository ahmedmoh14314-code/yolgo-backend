<?php

declare(strict_types=1);

namespace App\Services\Report;

use App\Models\ModerationCase;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The mobile-facing entry point for FILING a report from inside the app. It owns
 * the one piece the producer foundation deliberately left out — choosing the
 * moderation case a user report attaches to (auto-attach): reports of the same
 * category against the same subject aggregate into a single live (open /
 * investigating) case; a report against a subject with no live case opens one.
 * It then defers to {@see ReportIntakeService} to record the immutable report.
 *
 * A case opened this way has NO admin opener (`opened_by_admin_id` = null) and
 * writes no admin-audit row — it is not an admin action. The report row itself
 * (source=user, reporter_id) is the trail.
 */
final class ReportSubmissionService
{
    public function __construct(
        private readonly ReportIntakeService $intake,
    ) {}

    /**
     * File a user report and return the immutable report row (attached to the
     * case it joined or opened). The whole thing is one transaction so a report
     * never exists without its case, nor a case without its first report.
     */
    public function submit(
        User $reporter,
        string $subjectType,
        int $subjectId,
        string $category,
        string $reason,
    ): Report {
        return DB::transaction(fn (): Report => $this->intake->record(
            case: $this->resolveCase($subjectType, $subjectId, $category, $reason),
            source: Report::SOURCE_USER,
            reporter: $reporter,
            subjectType: $subjectType,
            subjectId: $subjectId,
            category: $category,
            reason: $reason,
        ));
    }

    /**
     * Find the live case this report joins, or open a fresh one. "Live" = an
     * open or investigating case for the SAME subject AND category; resolved /
     * dismissed cases never re-absorb a new report (a new one re-opens the
     * conversation). The first reporter's reason seeds the new case summary.
     */
    private function resolveCase(
        string $subjectType,
        int $subjectId,
        string $category,
        string $reason,
    ): ModerationCase {
        $existing = ModerationCase::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('category', $category)
            ->whereIn('status', [ModerationCase::STATUS_OPEN, ModerationCase::STATUS_INVESTIGATING])
            ->latest('id')
            ->first();

        if ($existing instanceof ModerationCase) {
            return $existing;
        }

        $case = new ModerationCase;
        $case->fill([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'category' => $category,
            'summary' => $reason,
            'source' => ModerationCase::SOURCE_IN_APP_REPORT,
        ]);
        // Controlled fields — a user report has no admin opener.
        $case->status = ModerationCase::STATUS_OPEN;
        $case->opened_by_admin_id = null;
        $case->save();

        return $case;
    }
}
