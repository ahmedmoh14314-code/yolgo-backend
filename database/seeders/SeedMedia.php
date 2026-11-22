<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Publishes the demo images bundled in database/seeders/assets onto the
 * public disk (served at /storage/seed/...), so seeded profile and vehicle
 * photo paths always point at files that exist. Credits: assets/CREDITS.md.
 *
 * Driver portraits are men only, by product decision for the demo dataset;
 * women's accounts are seeded without a photo (the app shows initials).
 */
final class SeedMedia
{
    /** Number of bundled portraits: assets/avatars/man-01.jpg … man-30.jpg. */
    public const AVATAR_COUNT = 30;

    /** Disk path of portrait $n (1-based, wraps around the bundled set). */
    public static function avatar(int $n): string
    {
        $index = (($n - 1) % self::AVATAR_COUNT) + 1;

        return self::publish(sprintf('avatars/man-%02d.jpg', $index));
    }

    /** Disk path of a bundled vehicle photo, e.g. "fiat-egea-1.jpg". */
    public static function vehicle(string $file): string
    {
        return self::publish('vehicles/'.$file);
    }

    private static function publish(string $relative): string
    {
        $target = 'seed/'.$relative;
        $disk = Storage::disk('public');

        if (! $disk->exists($target)) {
            $source = __DIR__.'/assets/'.$relative;
            $bytes = is_file($source) ? file_get_contents($source) : false;
            if ($bytes === false) {
                throw new RuntimeException("Missing seed asset: {$relative}");
            }
            $disk->put($target, $bytes);
        }

        return $target;
    }
}
