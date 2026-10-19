<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\AdminUser;
use App\Models\ModerationCase;
use App\Models\ModerationCaseNote;

/**
 * Adds internal notes to a moderation case. Thin: the request validates the body;
 * this writes the (append-only) note + one admin audit row.
 */
final class ModerationCaseNoteService
{
    public function __construct(
        private readonly AdminAuditLogger $audit,
    ) {}

    public function add(
        AdminUser $actor,
        ModerationCase $case,
        string $body,
        ?string $ip = null,
    ): ModerationCaseNote {
        $note = ModerationCaseNote::create([
            'moderation_case_id' => $case->getKey(),
            'admin_id' => $actor->getKey(),
            'body' => $body,
        ]);

        // Audit AFTER the write (codebase convention). No PII — only the linkage.
        $this->audit->record(
            actor: $actor,
            action: 'case.note_added',
            targetType: 'moderation_case',
            targetId: (int) $case->getKey(),
            ip: $ip,
        );

        return $note;
    }
}
