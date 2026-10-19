<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Exhaustive route matrix for manual QA: one driver based in each of Syria's
 * 14 governorates, each publishing 13 upcoming trips — one to every OTHER
 * governorate. 14 × 13 = 182 published, bookable trips covering every
 * ordered governorate pair (e.g. حمص → all others, دمشق → all others, …).
 *
 * Governorate names are the EXACT strings the mobile app uses
 * (src/data/syrianCities.ts, which equals the src/utils/syriaRouteAnchors.ts
 * labels), so the rider feed's client-side filter (origin_city /
 * destination_city) and the route-preview map both resolve correctly. The
 * area fields are not used by the feed, so they carry a neutral "المركز".
 *
 * OPT-IN — deliberately NOT registered in DatabaseSeeder. Run explicitly:
 *
 *     php artisan db:seed --class=SyriaAllRoutesTripsSeeder
 *
 * Idempotent + self-resetting: the 14 drivers are firstOrCreate'd (stable
 * accounts), and this seeder DELETES its own drivers' existing trips before
 * recreating them, so re-running always yields exactly 182 fresh upcoming
 * trips. That cascade also clears any seat-requests or chats left on a
 * previous run's seed trips, but it never touches demo data or real users —
 * it only ever scopes to the seeded drivers (emails under routes.test).
 *
 * Every seeded user's password is "password123".
 */
final class SyriaAllRoutesTripsSeeder extends Seeder
{
    private const PASSWORD = 'password123';

    /** key => Arabic label. Order mirrors the app's city picker. */
    private const GOVERNORATES = [
        'damascus' => 'دمشق',
        'rif_dimashq' => 'ريف دمشق',
        'aleppo' => 'حلب',
        'homs' => 'حمص',
        'hama' => 'حماة',
        'latakia' => 'اللاذقية',
        'tartus' => 'طرطوس',
        'idlib' => 'إدلب',
        'daraa' => 'درعا',
        'suwayda' => 'السويداء',
        'quneitra' => 'القنيطرة',
        'deir_ezzor' => 'دير الزور',
        'raqqa' => 'الرقة',
        'hasakah' => 'الحسكة',
    ];

    /** Small deterministic pool so cars vary across drivers. */
    private const VEHICLES = [
        ['make' => 'تويوتا', 'model' => 'كامري', 'color' => 'فضي'],
        ['make' => 'هيونداي', 'model' => 'سوناتا', 'color' => 'أبيض'],
        ['make' => 'كيا', 'model' => 'سيراتو', 'color' => 'أسود'],
        ['make' => 'سوزوكي', 'model' => 'سياز', 'color' => 'رمادي'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $drivers = $this->seedDrivers();

            // Reset this seeder's own trips so re-runs stay at exactly 182.
            $driverIds = array_map(static fn (User $u): int => $u->id, $drivers);
            $cleared = Trip::whereIn('driver_id', $driverIds)->delete();
            if ($cleared > 0) {
                $this->command->info("↺ Cleared {$cleared} trips from a previous run.");
            }

            $created = $this->seedTrips($drivers);

            $this->command->info("✓ Seeded {$created} trips across ".count($drivers).' governorate drivers (every ordered pair).');
        });
    }

    /**
     * @return array<string, User> key => driver
     */
    private function seedDrivers(): array
    {
        $drivers = [];
        $i = 0;

        foreach (self::GOVERNORATES as $key => $label) {
            $i++;

            /** @var User $user */
            $user = User::firstOrCreate(
                ['email' => "seed-routes-{$key}@routes.test"],
                [
                    'first_name' => 'سائق',
                    'last_name' => $label,
                    'phone' => '+963955'.str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                    'password' => Hash::make(self::PASSWORD),
                ],
            );

            $user->forceFill([
                'account_type' => 'driver',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ])->save();

            $v = self::VEHICLES[($i - 1) % count(self::VEHICLES)];
            Vehicle::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'make' => $v['make'],
                    'model' => $v['model'],
                    'color' => $v['color'],
                    'plate_number' => $label.' '.(100000 + $i),
                    'seat_count' => 4,
                    'year' => 2019 + ($i % 6),
                    'features' => ['ac'],
                ],
            );

            $drivers[$key] = $user;
        }

        return $drivers;
    }

    /**
     * @param  array<string, User>  $drivers
     */
    private function seedTrips(array $drivers): int
    {
        $keys = array_keys(self::GOVERNORATES);
        $n = count($keys);
        $counter = 0;
        $created = 0;

        // Round-robin over destination "rounds" (1..n-1). For round r,
        // origin i goes to (i + r) mod n — which is never i and, across all
        // rounds, hits every other governorate exactly once. Iterating
        // round-then-origin interleaves origins in departure order, so the
        // feed (sorted by departure asc) shows variety on the first page
        // instead of 13 trips from one governorate.
        for ($round = 1; $round < $n; $round++) {
            foreach ($keys as $oi => $originKey) {
                $destKey = $keys[($oi + $round) % $n];
                $origin = self::GOVERNORATES[$originKey];
                $dest = self::GOVERNORATES[$destKey];
                $counter++;

                $trip = new Trip([
                    'driver_id' => $drivers[$originKey]->id,
                    'origin_city' => $origin,
                    'origin_area' => 'المركز',
                    'destination_city' => $dest,
                    'destination_area' => 'المركز',
                    'departure_at' => Carbon::now()->addHours(12 + $counter),
                    'available_seats' => 1 + ($counter % 4),
                    'price' => 20000 + (($oi + $round) % 8) * 5000,
                    'currency' => 'SYP',
                    'notes' => "رحلة تجريبية — {$origin} ← {$dest}",
                    'features' => ['ac'],
                    'is_women_only' => false,
                ]);
                $trip->forceFill(['status' => Trip::STATUS_PUBLISHED])->save();
                $created++;
            }
        }

        return $created;
    }
}
