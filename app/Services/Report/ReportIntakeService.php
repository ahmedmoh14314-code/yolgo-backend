<?php

declare(strict_types=1);

namespace App\Services\Report;

use App\Models\ModerationCase;
use App\Models\Report;
use App\Models\User;
use InvalidArgumentException;

/**
 * The single entry point for PRODUCING a report. The future mobile reporting
 * endpoint and any automated system signal both call this — so there is exactly
 * one place a report is born and no producer ever duplicates the rules.
 *
 * This service ONLY records the producer fact. It never touches the case
 * workflow (no suspend/cancel/resolve), writes no audit row (reports carry no
 * audit trail of their own), and does not open or mutate cases: the caller
 * supplies the existing case the report attaches to. Choosing/creating that case
 * (auto-attach) is a separate, later concern — kept out of the foundation.
 */
final class ReportIntakeService
{
    /**
     * Record an immutable report against an existing moderation case.
     *
     * @param  ModerationCase  $case  the case this report feeds
     * @param  string  $source  Report::SOURCE_USER | Report::SOURCE_SYSTEM
     * @param  User|null  $reporter  the producing user; REQUIRED for `user`, MUST be null for `system`
     * @param  string  $subjectType  a supported subject alias (user | trip)
     * @param  string  $category  a supported moderation category
     * @param  string  $reason  the producer's free-text reason
     *
     * @throws InvalidArgumentException on an unknown source/subject/category or a reporter/source mismatch
     */
    public function record(
        ModerationCase $case,
        string $source,
        ?User $reporter,
        string $subjectType,
        int $subjectId,
        string $category,
        string $reason,
    ): Report {
        if (! in_array($source, Report::SOURCES, true)) {
            throw new InvalidArgumentException("Unknown report source [{$source}].");
        }

        // A user report MUST name its reporter; a system report MUST NOT.
        if ($source === Report::SOURCE_USER && ! $reporter instanceof User) {
            throw new InvalidArgumentException('A user-sourced report requires a reporter.');
        }
        if ($source === Report::SOURCE_SYSTEM && $reporter !== null) {
            throw new InvalidArgumentException('A system-sourced report must not have a reporter.');
        }

        // Subject + category vocabulary is canonical on ModerationCase (reports
        // and cases share it) — validate against it rather than redefining it.
        if (! array_key_exists($subjectType, ModerationCase::SUBJECT_TYPES)) {
            throw new InvalidArgumentException("Unsupported report subject type [{$subjectType}].");
        }
        if (! in_array($category, ModerationCase::CATEGORIES, true)) {
            throw new InvalidArgumentException("Unsupported report category [{$category}].");
        }

        return Report::create([
            'moderation_case_id' => $case->getKey(),
            'source' => $source,
            'reporter_id' => $reporter?->getKey(),
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'category' => $category,
            'reason' => $reason,
        ]);
    }
}
