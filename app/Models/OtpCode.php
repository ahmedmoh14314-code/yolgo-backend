<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per issued OTP. Immutable-ish — only `attempts` and `consumed_at`
 * are ever updated after creation, both via explicit writes (not mass
 * assignment). The model has no updated_at timestamp for this reason.
 *
 * Mass-assignment guard: `attempts`, `consumed_at`, and `created_at` are
 * NOT fillable. They're set through explicit attribute assignment or
 * increment() calls.
 */
#[Fillable(['user_id', 'phone', 'code_hash', 'expires_at'])]
class OtpCode extends Model
{
    protected $table = 'otp_codes';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'created_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
