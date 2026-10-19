<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A single photo attached to a vehicle.
 *
 * `kind` is one of:
 *   - 'exterior'  — outside/front/back of the car
 *   - 'interior'  — inside view
 *   - 'other'     — anything else the driver wants to share
 *
 * Enforced via the allowlist in DriverProfileController (not at the
 * DB level, so we can add new kinds without a migration).
 */
#[Fillable(['vehicle_id', 'kind', 'path'])]
class VehiclePhoto extends Model
{
    public const KIND_EXTERIOR = 'exterior';

    public const KIND_INTERIOR = 'interior';

    public const KIND_OTHER = 'other';

    public const KINDS = [
        self::KIND_EXTERIOR,
        self::KIND_INTERIOR,
        self::KIND_OTHER,
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function url(): ?string
    {
        if ($this->path === null || $this->path === '') {
            return null;
        }

        return Storage::disk('public')->url($this->path);
    }
}
