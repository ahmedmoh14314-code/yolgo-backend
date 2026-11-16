<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Geo\TurkeyProvinces;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * OPTIONAL development seeder (not part of DatabaseSeeder): one published
 * trip for every ordered pair of 12 regionally spread provinces (12 × 11 =
 * 132 trips), to exercise search and the Turkey route preview across the
 * whole country — Marmara, Aegean, Mediterranean, Central and Eastern
 * Anatolia, Black Sea and the South-East.
 *
 *     php artisan db:seed --class=TurkeyRoutesTripsSeeder
 *
 * Idempotent: drivers are reused and their previous trips cleared.
 */
final class TurkeyRoutesTripsSeeder extends Seeder
{
    private const PASSWORD = 'password123';

    /** Stable province ids (see resources/data/turkey-provinces.json). */
    public const PROVINCES = [
        'istanbul', 'edirne', 'izmir', 'antalya', 'ankara', 'konya',
        'samsun', 'trabzon', 'erzurum', 'van', 'diyarbakir', 'gaziantep',
    ];

    /** Small deterministic pool so cars vary across drivers. */
    private const VEHICLES = [
        ['make' => 'Fiat', 'model' => 'Egea', 'color' => 'White'],
        ['make' => 'Renault', 'model' => 'Clio', 'color' => 'Grey'],
        ['make' => 'Toyota', 'model' => 'Corolla', 'color' => 'Silver'],
        ['make' => 'Hyundai', 'model' => 'i20', 'color' => 'Black'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $drivers = $this->seedDrivers();

            $cleared = Trip::whereIn('driver_id', array_map(static fn (User $u): int => $u->id, $drivers))->delete();
            if ($cleared > 0) {
                $this->command?->info("↺ Cleared {$cleared} trips from a previous run.");
            }

            $created = $this->seedTrips($drivers);
            $this->command?->info("✓ Seeded {$created} trips across ".count($drivers).' province drivers (every ordered pair).');
        });
    }

    /**
     * @return array<string, User> province id => driver
     */
    private function seedDrivers(): array
    {
        $drivers = [];

        foreach (self::PROVINCES as $i => $id) {
            $plate = TurkeyProvinces::all()[$id]['plate'];

            /** @var User $user */
            $user = User::firstOrCreate(
                ['email' => "seed-routes-{$id}@routes.test"],
                [
                    'first_name' => 'Driver',
                    'last_name' => TurkeyProvinces::name($id, 'tr'),
                    'phone' => '+905550'.str_pad((string) ($i + 1), 6, '0', STR_PAD_LEFT),
                    'password' => Hash::make(self::PASSWORD),
                ],
            );

            $user->forceFill([
                'account_type' => 'driver',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ])->save();

            $v = self::VEHICLES[$i % count(self::VEHICLES)];
            Vehicle::firstOrCreate(['user_id' => $user->id], [
                'make' => $v['make'],
                'model' => $v['model'],
                'color' => $v['color'],
                'plate_number' => sprintf('%02d YG %03d', $plate, 100 + $i),
                'seat_count' => 4,
                'year' => 2019 + ($i % 6),
                'features' => ['ac'],
            ]);

            $drivers[$id] = $user;
        }

        return $drivers;
    }

    /**
     * @param  array<string, User>  $drivers
     */
    private function seedTrips(array $drivers): int
    {
        $n = count(self::PROVINCES);
        $created = 0;

        for ($round = 1; $round < $n; $round++) {
            foreach (self::PROVINCES as $oi => $origin) {
                $destination = self::PROVINCES[($oi + $round) % $n];
                $created++;

                $trip = new Trip([
                    'driver_id' => $drivers[$origin]->id,
                    'origin_city' => $origin,
                    'origin_area' => 'Merkez',
                    'destination_city' => $destination,
                    'destination_area' => 'Merkez',
                    'departure_at' => Carbon::now()->addHours(12 + $created),
                    'available_seats' => 1 + ($created % 4),
                    'price' => 250 + (($oi + $round) % 8) * 50,
                    'currency' => Trip::CURRENCY_TRY,
                    'features' => ['ac'],
                    'is_women_only' => false,
                ]);
                $trip->forceFill(['status' => Trip::STATUS_PUBLISHED])->save();
            }
        }

        return $created;
    }
}
