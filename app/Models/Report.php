<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A Report — an immutable PRODUCER record. Something (a user via the future app,
 * or an automated system signal) reported a subject; the report is filed against
 * exactly one moderation Case, which remains the workflow entity. Status,
 * actions and resolution all live on the Case — never here.
 *
 * Reports are producers ONLY: they FEED cases. They carry no workflow and no
 * audit trail of their own (that would duplicate the case's). They are
 * append-only — created once, never updated or deleted (enforced below +
 * `created_at` only, no `updated_at`).
 *
 * The subject reuses the same generic alias vocabulary as ModerationCase (kept
 * canonical there on purpose), so a new target type is a one-line allowlist
 * entry on the case model, never a schema change.
 */
#[Fillable(['moderation_case_id', 'source', 'reporter_id', 'subject_type', 'subject_id', 'category', 'reason'])]
class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory;

    /** Immutable producer record: managed `created_at` only, no `updated_at`. */
    public const UPDATED_AT = null;

    public const SOURCE_USER = 'user';

    public const SOURCE_SYSTEM = 'system';

    /** @var list<string> */
    public const SOURCES = [
        self::SOURCE_USER,
        self::SOURCE_SYSTEM,
    ];

    /**
     * Enforce immutability at the model layer: once created, a report can never
     * be updated. The producer foundation must guarantee append-only history,
     * independent of any caller's discipline.
     */
    protected static function booted(): void
    {
        static::updating(static function (Report $report): void {
            throw new LogicException('Reports are immutable and cannot be updated.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reporter_id' => 'integer',
            'subject_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ModerationCase, $this> */
    public function moderationCase(): BelongsTo
    {
        return $this->belongsTo(ModerationCase::class, 'moderation_case_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
