<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\SeatRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * `status`, `active_slot`, and `was_accepted_at` are NOT in $fillable —
 *  written only by App\Support\StateMachines\SeatRequestLifecycle::transition()
 *  on status changes (it also frees `active_slot` on terminal transitions and
 *  stamps `was_accepted_at` once, monotonically, on acceptance). Slot
 *  acquisition at creation happens in SeatRequestService::create.
 * `rider_last_read_at` / `driver_last_read_at` are NOT in $fillable — set
 *  via ChatService::markRead.
 */
#[Fillable(['user_id', 'trip_id', 'seats_count'])]
class SeatRequest extends Model
{
    /** @use HasFactory<SeatRequestFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rider_last_read_at' => 'datetime',
            'driver_last_read_at' => 'datetime',
            'was_accepted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->ofMany([
            'created_at' => 'max',
            'id' => 'max',
        ]);
    }
}
