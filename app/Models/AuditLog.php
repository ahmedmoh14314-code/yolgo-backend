<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An immutable trust-audit record. Written only by
 * App\Services\Audit\AuditLogger — never updated, never mass-assigned from
 * request input. `$timestamps` is false because the row carries `created_at`
 * only (audit rows are never modified after insert).
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'entity_type',
        'entity_id',
        'action',
        'metadata',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** The actor who performed the action (nullable for system events). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
