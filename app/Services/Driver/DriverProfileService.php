<?php

declare(strict_types=1);

namespace App\Services\Driver;

use App\Exceptions\StateConflictException;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePhoto;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Driver profile + vehicle + photo domain logic. The controller owns only
 * the HTTP boundary (reading the request); this service receives primitives
 * (an UploadedFile or a base64 string), never the Request itself.
 */
final class DriverProfileService
{
    /**
     * Hard cap on how many photos a driver can attach — protects storage
     * and keeps the UI bounded.
     */
    private const MAX_PHOTOS_PER_VEHICLE = 8;

    public function __construct(
        private readonly DriverEligibilityService $eligibility,
    ) {}

    /**
     * Full driver state for the profile screen.
     *
     * @return array{user: User, vehicle: Vehicle|null, can_publish: bool, blockers: list<string>}
     */
    public function profile(User $user): array
    {
        $this->assertDriver($user);
        $user->load(['vehicle.photos']);

        $result = $this->eligibility->check($user);

        return [
            'user' => $user,
            'vehicle' => $user->vehicle,
            'can_publish' => $result['can_publish'],
            'blockers' => $result['blockers'],
        ];
    }

    /**
     * Upload or replace the profile photo. Returns the public URL.
     */
    public function updateProfilePhoto(
        User $user,
        ?UploadedFile $file,
        ?string $base64,
        ?string $photoName,
    ): string {
        $this->assertDriver($user);

        // Delete the old photo first (preserves prior behavior).
        if ($user->profile_photo_path !== null && $user->profile_photo_path !== '') {
            Storage::disk('public')->delete($user->profile_photo_path);
        }

        $path = $this->storePhoto($file, $base64, $photoName, "profile-photos/{$user->id}");

        $user->forceFill(['profile_photo_path' => $path])->save();

        return Storage::disk('public')->url($path);
    }

    /**
     * Create or fully replace the user's vehicle.
     *
     * @param  array<string, mixed>  $data
     */
    public function upsertVehicle(User $user, array $data): Vehicle
    {
        $this->assertDriver($user);

        $vehicle = DB::transaction(function () use ($user, $data): Vehicle {
            $vehicle = Vehicle::where('user_id', $user->id)->first();

            if ($vehicle !== null) {
                $vehicle->update($data);
            } else {
                $vehicle = new Vehicle($data);
                $vehicle->user_id = $user->id;
                $vehicle->save();
            }

            return $vehicle;
        });

        return $vehicle->load('photos');
    }

    /**
     * Add a vehicle photo. The vehicle-exists (409) and cap (409) checks run
     * BEFORE the file is stored, so a rejected upload never orphans a file.
     */
    public function addVehiclePhoto(
        User $user,
        string $kind,
        ?UploadedFile $file,
        ?string $base64,
        ?string $photoName,
    ): Vehicle {
        $this->assertDriver($user);

        $vehicle = $user->vehicle;

        if ($vehicle === null) {
            throw StateConflictException::because('vehicle_required', __('drivers.errors.vehicle_required'));
        }

        if ($vehicle->photos()->count() >= self::MAX_PHOTOS_PER_VEHICLE) {
            throw StateConflictException::because('vehicle_photo_limit_reached',
                __('drivers.errors.max_photos', ['max' => self::MAX_PHOTOS_PER_VEHICLE])
            );
        }

        $path = $this->storePhoto($file, $base64, $photoName, "vehicle-photos/{$user->id}");

        DB::transaction(function () use ($vehicle, $kind, $path): void {
            VehiclePhoto::create([
                'vehicle_id' => $vehicle->id,
                'kind' => $kind,
                'path' => $path,
            ]);
        });

        return $vehicle->load('photos');
    }

    /**
     * Remove a vehicle photo that belongs to the caller's own vehicle.
     * Deletes the stored file then the row.
     */
    public function deleteVehiclePhoto(User $user, int $photoId): Vehicle
    {
        $this->assertDriver($user);

        $vehicle = $user->vehicle;
        if ($vehicle === null) {
            throw new AuthorizationException(__('drivers.errors.no_vehicle'));
        }

        /** @var VehiclePhoto|null $photo */
        $photo = VehiclePhoto::where('id', $photoId)
            ->where('vehicle_id', $vehicle->id)
            ->first();

        if ($photo === null) {
            abort(404);
        }

        DB::transaction(function () use ($photo): void {
            if ($photo->path !== '' && $photo->path !== null) {
                Storage::disk('public')->delete($photo->path);
            }
            $photo->delete();
        });

        return $vehicle->load('photos');
    }

    /**
     * Riders must never reach driver-specific endpoints.
     */
    private function assertDriver(User $user): void
    {
        if (! $user->isDriver()) {
            throw new AuthorizationException(__('drivers.errors.drivers_only'));
        }
    }

    /**
     * Persist a photo that arrived either as a multipart UploadedFile or as a
     * base64 string ('photo_base64' + 'photo_name'). Returns the storage path.
     *
     * The base64 branch is a narrow fallback for React Native dev builds
     * talking to `php artisan serve` (chunked multipart is rejected by the
     * built-in server). Multipart remains canonical and is already validated
     * (image|mimes|max) by the Form Request; the base64 branch re-checks size,
     * decoded image content, and extension here because no validation rule can
     * inspect it.
     */
    private function storePhoto(
        ?UploadedFile $file,
        ?string $base64,
        ?string $photoName,
        string $directory,
    ): string {
        if ($base64 !== null && $base64 !== '') {
            $maxBytes = 5 * 1024 * 1024;

            // Reject oversized payloads BEFORE decoding. base64 encodes 3
            // bytes per 4 chars, so the decoded size is at most
            // (len / 4 * 3) minus padding — an exact upper bound we can test
            // against the 5 MB cap up front, so a large (or malicious)
            // payload is never materialised in memory just to be rejected.
            $len = strlen($base64);
            $padding = 0;
            if ($len > 0 && $base64[$len - 1] === '=') {
                $padding++;
                if ($len > 1 && $base64[$len - 2] === '=') {
                    $padding++;
                }
            }
            $estimatedBytes = intdiv($len, 4) * 3 - $padding;
            if ($estimatedBytes > $maxBytes) {
                throw ValidationException::withMessages([
                    'photo_base64' => [__('drivers.validation.photo_max_size')],
                ]);
            }

            // Decode once, strictly (rejects whitespace / invalid alphabet —
            // e.g. an accidental data-URI prefix).
            $binary = base64_decode($base64, strict: true);

            if ($binary === false || $binary === '') {
                throw ValidationException::withMessages([
                    'photo_base64' => [__('drivers.validation.photo_invalid_format')],
                ]);
            }

            // Exact post-decode guard, cheap defence-in-depth. The pre-check
            // is an upper bound, so this should never fire on a payload that
            // passed it.
            if (strlen($binary) > $maxBytes) {
                throw ValidationException::withMessages([
                    'photo_base64' => [__('drivers.validation.photo_max_size')],
                ]);
            }

            $name = $photoName ?? 'photo.jpg';
            $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                throw ValidationException::withMessages([
                    'photo_name' => [__('drivers.validation.photo_mimes')],
                ]);
            }

            $imageInfo = @getimagesizefromstring($binary);
            $canonicalExtensions = [
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_WEBP => 'webp',
            ];
            $imageType = is_array($imageInfo) ? ($imageInfo[2] ?? null) : null;

            if (! is_int($imageType) || ! array_key_exists($imageType, $canonicalExtensions)) {
                throw ValidationException::withMessages([
                    'photo_base64' => [__('drivers.validation.photo_valid_image')],
                ]);
            }

            $filename = Str::uuid()->toString().'.'.$canonicalExtensions[$imageType];
            $path = $directory.'/'.$filename;

            Storage::disk('public')->put($path, $binary);

            return $path;
        }

        return $file->store($directory, 'public');
    }
}
