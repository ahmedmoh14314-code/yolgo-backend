<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ModerationCaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A moderation Case — the unit of work the ops team OPENS, reviews and resolves
 * (Phase 3 reports workflow). The subject is generic (`subject_type` alias +
 * `subject_id`); see the create migration for why no Eloquent morph map is used.
 *
 * `status` and `opened_by_admin_id` are NOT fillable — they are controlled
 * lifecycle/ownership fields, set explicitly by the service (mirrors how Trip
 * keeps `status` out of $fillable).
 */
#[Fillable(['subject_type', 'subject_id', 'category', 'summary', 'source'])]
class ModerationCase extends Model
{
    /** @use HasFactory<ModerationCaseFactory> */
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_INVESTIGATING = 'investigating';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_DISMISSED = 'dismissed';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_INVESTIGATING,
        self::STATUS_RESOLVED,
        self::STATUS_DISMISSED,
    ];

    /** @var list<string> */
    public const CATEGORIES = [
        'safety',
        'scam_fraud',
        'harassment_inappropriate',
        'unsafe_trip',
        'no_show_cancellation_abuse',
        'other',
    ];

    public const SOURCE_SUPPORT_EMAIL = 'support_email';

    public const SOURCE_PHONE_WHATSAPP = 'phone_whatsapp';

    public const SOURCE_PROACTIVE = 'proactive';

    /** A case opened by a user's in-app report (the mobile reporting flow). */
    public const SOURCE_IN_APP_REPORT = 'in_app_report';

    /** @var list<string> */
    public const SOURCES = [
        self::SOURCE_SUPPORT_EMAIL,
        self::SOURCE_PHONE_WHATSAPP,
        self::SOURCE_PROACTIVE,
        self::SOURCE_IN_APP_REPORT,
    ];

    public const SUBJECT_USER = 'user';

    public const SUBJECT_TRIP = 'trip';

    /**
     * Subject aliases CURRENTLY supported, mapped to their model class for
     * existence validation (and later resolution). The DB column accepts any
     * string, so a NEW target type is a one-line addition here — never a schema
     * change.
     *
     * @var array<string, class-string<Model>>
     */
    public const SUBJECT_TYPES = [
        self::SUBJECT_USER => User::class,
        self::SUBJECT_TRIP => Trip::class,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
        ];
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function openedByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'opened_by_admin_id');
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'assigned_admin_id');
    }

    /** @return HasMany<ModerationCaseAction, $this> */
    public function actions(): HasMany
    {
        return $this->hasMany(ModerationCaseAction::class, 'moderation_case_id');
    }

    /** @return HasMany<ModerationCaseNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(ModerationCaseNote::class, 'moderation_case_id');
    }

    /**
     * The producer reports filed against this case (in-app / system signals).
     * Reports feed the case; the case owns the workflow, not the other way round.
     *
     * @return HasMany<Report, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'moderation_case_id');
    }
}
