<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * One vehicle per user in MVP (user_id has a unique constraint).
 * user_id is NOT in $fillable — it's set explicitly at creation time.
 * photo_path is NOT in $fillable — set explicitly via the upload endpoint.
 */
#[Fillable(['make', 'model', 'color', 'plate_number', 'seat_count', 'year', 'features'])]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seat_count' => 'integer',
            'year' => 'integer',
            'features' => 'array',
            // Set while the owner is in rider mode; NULL means active.
            // The row is preserved either way (see AccountTypeSwitchService).
            'archived_at' => 'datetime',
        ];
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(VehiclePhoto::class)->orderBy('id');
    }

    /**
     * URL of the legacy single-photo column (pre-multi-photo era).
     * Kept so existing clients that still read `photo_url` don't
     * break, but new uploads go to the `vehicle_photos` table.
     */
    public function photoUrl(): ?string
    {
        if ($this->photo_path === null || $this->photo_path === '') {
            return null;
        }

        return Storage::disk('public')->url($this->photo_path);
    }
}
