<?php

declare(strict_types=1);

namespace App\Support\Geo;

use RuntimeException;

/**
 * Turkey's 81 provinces — the single source of truth for trip locations.
 *
 * Data: resources/data/turkey-provinces.json (the mobile app ships an
 * identical copy at src/data/turkeyProvinces.json; both repos test the same
 * invariants). Each province has a stable, language-neutral ASCII `id`
 * (e.g. "istanbul", "sanliurfa") that is what trips store in
 * origin_city / destination_city. Display names are looked up per locale and
 * never stored, so changing the UI language never changes trip data.
 */
final class TurkeyProvinces
{
    /** @var array<string, array{id: string, plate: int, name_tr: string, name_en: string, lat: float, lng: float}>|null */
    private static ?array $byId = null;

    /**
     * @return array<string, array{id: string, plate: int, name_tr: string, name_en: string, lat: float, lng: float}>
     */
    public static function all(): array
    {
        if (self::$byId === null) {
            $path = resource_path('data/turkey-provinces.json');
            $rows = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

            if (! is_array($rows)) {
                throw new RuntimeException('Invalid province dataset.');
            }

            self::$byId = [];
            foreach ($rows as $row) {
                self::$byId[$row['id']] = $row;
            }
        }

        return self::$byId;
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::all());
    }

    public static function exists(?string $id): bool
    {
        return $id !== null && isset(self::all()[$id]);
    }

    /**
     * Display name in the given locale (Turkish for "tr", English otherwise).
     * Unknown values — e.g. free-text cities on trips created before the
     * province whitelist — are returned unchanged.
     */
    public static function name(?string $id, ?string $locale = null): string
    {
        if ($id === null || $id === '') {
            return '';
        }

        $province = self::all()[$id] ?? null;
        if ($province === null) {
            return $id;
        }

        $locale ??= app()->getLocale();

        return str_starts_with($locale, 'tr') ? $province['name_tr'] : $province['name_en'];
    }
}
