<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\AdminUser;
use App\Models\ModerationCase;

/**
 * Opens moderation cases (Phase 3 reports workflow, Slice 1 — intake). Thin:
 * the request validates input; this writes the case and records exactly one
 * immutable audit row (`case.opened`). Triage / resolve / linking external
 * reports land in later slices.
 */
final class ModerationCaseService
{
    public function __construct(
        private readonly AdminAuditLogger $audit,
    ) {}

    public function open(
        AdminUser $actor,
        string $subjectType,
        int $subjectId,
        string $category,
        string $summary,
        string $source,
        ?string $ip = null,
    ): ModerationCase {
        $case = new ModerationCase;
        $case->fill([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'category' => $category,
            'summary' => $summary,
            'source' => $source,
        ]);
        // Controlled fields (not fillable) — set explicitly.
        $case->status = ModerationCase::STATUS_OPEN;
        $case->opened_by_admin_id = $actor->getKey();
        $case->save();

        // The opener is the acting admin — set the relation so the resource
        // formats `opened_by` without an extra query.
        $case->setRelation('openedByAdmin', $actor);

        // Audit AFTER the write (codebase convention). No PII — only operational
        // context: which subject, category and source.
        $this->audit->record(
            actor: $actor,
            action: 'case.opened',
            targetType: 'moderation_case',
            targetId: (int) $case->getKey(),
            metadata: [
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'category' => $category,
                'source' => $source,
            ],
            ip: $ip,
        );

        return $case;
    }
}
