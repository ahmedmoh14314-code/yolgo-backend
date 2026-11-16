<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\TripFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * `status` is NOT in $fillable — written only by
 * App\Support\StateMachines\TripLifecycle::transition() (interactive paths)
 * and the trips:expire-stale scheduler's guarded bulk update.
 */
#[Fillable([
    'driver_id', 'origin_city', 'origin_area',
    'destination_city', 'destination_area',
    'departure_at', 'available_seats', 'price', 'currency', 'notes',
    'features', 'is_women_only',
])]
class Trip extends Model
{
    /** @use HasFactory<TripFactory> */
    use HasFactory;

    // Yolgo operates in Turkey: Turkish lira only. Prices are whole lira
    // stored as integers (no kuruş, no floats). Mirrored in
    // StoreTripRequest / UpdateTripRequest.
    public const CURRENCY_TRY = 'TRY';

    public const CURRENCIES = [self::CURRENCY_TRY];

    /** Highest per-seat price accepted, in whole lira. */
    public const PRICE_MAX = 100000;

    // Legacy codes from the inherited data model. Never accepted for new
    // trips; kept only so old rows remain readable.
    public const CURRENCY_SYP = 'SYP';

    public const CURRENCY_USD = 'USD';

    /** @var array<string, mixed> */
    protected $attributes = [
        'currency' => self::CURRENCY_TRY,
    ];

    // Status constants — no raw strings anywhere outside this model.
    public const STATUS_PUBLISHED = 'published';

    public const STATUS_FULL = 'full';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Set by the trips:expire-stale scheduler when a published/full trip
     * passes its grace period without ever being started. Distinct from
     * `cancelled` (active driver action) and `completed` (trip happened).
     * Terminal — no further transitions allowed.
     */
    public const STATUS_EXPIRED = 'expired';

    /** Statuses considered terminal — chat write-gate flips off; no
     *  further status transitions allowed; auto-expire skips them. */
    public const TERMINAL_STATUSES = [
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
        self::STATUS_EXPIRED,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'departure_at' => 'datetime',
            'available_seats' => 'integer',
            'price' => 'integer',
            'features' => 'array',
            'is_women_only' => 'boolean',
            // Audit timestamps for the auto-expire / zombie-complete
            // scheduler. NULL on driver-initiated transitions.
            'expired_at' => 'datetime',
            'auto_completed_at' => 'datetime',
        ];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function seatRequests(): HasMany
    {
        return $this->hasMany(SeatRequest::class);
    }
}
