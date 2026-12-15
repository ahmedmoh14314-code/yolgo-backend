<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePhoto;
use App\Support\Geo\TurkeyProvinces;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Showcase dataset for demos: 24 drivers based in Turkey's main cities,
 * each with a portrait, a real photo of their car model, and two weeks of
 * outbound + return trips to realistic destinations (~330 trips).
 *
 *   - Prices scale with road distance (great-circle × 1.3), rounded to 25 ₺.
 *   - Departures fall on everyday slots (07:00 … 20:30, Turkish time) over the next 14 days.
 *   - Pick-up / drop-off areas use well-known districts and bus terminals.
 *   - Deterministic: the same driver always gets the same pattern.
 *
 * Idempotent. A re-run keeps every trip that already has a seat request
 * (so demo bookings survive) and regenerates the rest relative to now.
 * Password for every account: "password123".
 */
final class ShowcaseSeeder extends Seeder
{
    public const PASSWORD = 'password123';

    public const EMAIL_DOMAIN = 'yolgo.demo';

    /** Daily departure slots (hour, minute). */
    private const SLOTS = [[7, 0], [8, 30], [10, 0], [12, 30], [14, 0], [16, 30], [18, 0], [20, 30]];

    /** Pick-up areas by province; anything else uses Merkez / Otogar. */
    private const AREAS = [
        'istanbul' => ['Kadıköy', 'Beşiktaş', 'Esenler Otogarı', 'Ataşehir', 'Bakırköy', 'Pendik'],
        'ankara' => ['Kızılay', 'Çankaya', 'AŞTİ Otogarı', 'Batıkent'],
        'izmir' => ['Konak', 'Bornova', 'Karşıyaka', 'İzmir Otogarı'],
        'bursa' => ['Nilüfer', 'Osmangazi', 'Bursa Terminali'],
        'antalya' => ['Muratpaşa', 'Konyaaltı', 'Antalya Otogarı'],
        'konya' => ['Selçuklu', 'Meram', 'Konya Otogarı'],
        'adana' => ['Seyhan', 'Çukurova', 'Adana Otogarı'],
        'gaziantep' => ['Şahinbey', 'Şehitkamil'],
        'kayseri' => ['Melikgazi', 'Kocasinan'],
        'eskisehir' => ['Odunpazarı', 'Tepebaşı'],
        'samsun' => ['Atakum', 'İlkadım'],
        'trabzon' => ['Ortahisar', 'Meydan'],
        'mersin' => ['Yenişehir', 'Mezitli'],
        'denizli' => ['Pamukkale', 'Merkezefendi'],
        'kocaeli' => ['İzmit', 'Gebze'],
        'diyarbakir' => ['Kayapınar', 'Bağlar'],
    ];

    /**
     * Vehicle catalogue: make, model, colour as photographed, photo, seats, year.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: int, 5: int}>
     */
    private const VEHICLES = [
        ['Fiat', 'Egea Cross', 'Grey', 'fiat-egea-1.jpg', 4, 2022],
        ['Fiat', 'Egea Cross', 'Black', 'fiat-egea-2.jpg', 4, 2023],
        ['Renault', 'Clio', 'Silver', 'renault-clio-v-2.jpg', 4, 2023],
        ['Renault', 'Megane Sedan', 'White', 'renault-megane-iv-sedan-1.jpg', 4, 2021],
        ['Renault', 'Megane Sedan', 'White', 'renault-megane-iv-sedan-2.jpg', 4, 2022],
        ['Toyota', 'Corolla', 'Brown', 'toyota-corolla-e210-2.jpg', 4, 2023],
        ['Volkswagen', 'Passat', 'Black', 'volkswagen-passat-b8-1.jpg', 4, 2020],
        ['Hyundai', 'i20', 'Grey', 'hyundai-i20-2020-1.jpg', 4, 2021],
        ['Ford', 'Focus', 'Red', 'ford-focus-iv-1.jpg', 4, 2020],
        ['Ford', 'Focus', 'White', 'ford-focus-iv-2.jpg', 4, 2022],
        ['Honda', 'Civic Sedan', 'Black', 'honda-civic-x-sedan-1.jpg', 4, 2020],
        ['Honda', 'Civic Sedan', 'Black', 'honda-civic-x-sedan-2.jpg', 4, 2021],
        ['Dacia', 'Duster', 'Orange', 'dacia-duster-ii-2.jpg', 4, 2022],
        ['Peugeot', '3008', 'White', 'peugeot-3008-ii-1.jpg', 4, 2021],
        ['Peugeot', '3008', 'White', 'peugeot-3008-ii-2.jpg', 4, 2023],
        ['Opel', 'Astra', 'Black', 'opel-astra-k-1.jpg', 4, 2019],
        ['Opel', 'Astra', 'Black', 'opel-astra-k-2.jpg', 4, 2020],
        ['Skoda', 'Octavia', 'Red', 'skoda-octavia-iv-1.jpg', 4, 2022],
        ['Skoda', 'Octavia', 'Blue', 'skoda-octavia-iv-2.jpg', 4, 2023],
        ['Volkswagen', 'Golf', 'Blue', 'volkswagen-golf-viii-1.jpg', 4, 2022],
        ['Volkswagen', 'Golf', 'Blue', 'volkswagen-golf-viii-2.jpg', 4, 2021],
        ['Togg', 'T10X', 'Blue', 'togg-t10x-1.jpg', 4, 2024],
        ['Togg', 'T10X', 'Black', 'togg-t10x-2.jpg', 4, 2025],
        ['Toyota', 'Corolla', 'White', 'toyota-corolla-e210-1.jpg', 4, 2022],
    ];

    /**
     * Drivers: first name, last name, home province, destinations.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: list<string>}>
     */
    private const DRIVERS = [
        ['Mustafa', 'Koç', 'istanbul', ['ankara', 'bursa', 'izmir', 'eskisehir', 'kocaeli', 'edirne', 'tekirdag']],
        ['Arda', 'Aksoy', 'istanbul', ['ankara', 'sakarya', 'bolu', 'canakkale', 'balikesir', 'bursa', 'izmir']],
        ['Serkan', 'Doğan', 'istanbul', ['izmir', 'antalya', 'bursa', 'eskisehir', 'kocaeli', 'ankara', 'edirne']],
        ['Oğuz', 'Yıldız', 'istanbul', ['ankara', 'tekirdag', 'canakkale', 'sakarya', 'bursa', 'bolu', 'balikesir']],
        ['Hakan', 'Polat', 'ankara', ['istanbul', 'eskisehir', 'konya', 'kayseri', 'samsun', 'bolu', 'kirikkale']],
        ['Kerem', 'Aydemir', 'ankara', ['izmir', 'antalya', 'afyonkarahisar', 'istanbul', 'eskisehir', 'konya', 'corum']],
        ['Volkan', 'Erdem', 'ankara', ['samsun', 'kayseri', 'nevsehir', 'istanbul', 'konya', 'sivas', 'eskisehir']],
        ['Selim', 'Kurt', 'izmir', ['istanbul', 'manisa', 'aydin', 'denizli', 'mugla', 'ankara', 'balikesir']],
        ['Tolga', 'Özdemir', 'izmir', ['antalya', 'usak', 'canakkale', 'manisa', 'istanbul', 'aydin', 'denizli']],
        ['Barış', 'Çetin', 'izmir', ['ankara', 'mugla', 'balikesir', 'bursa', 'aydin', 'manisa', 'afyonkarahisar']],
        ['Onur', 'Kılıç', 'bursa', ['istanbul', 'izmir', 'ankara', 'eskisehir', 'balikesir', 'canakkale', 'kocaeli']],
        ['Cem', 'Avcı', 'antalya', ['istanbul', 'ankara', 'izmir', 'konya', 'isparta', 'burdur', 'mugla']],
        ['Okan', 'Şimşek', 'antalya', ['denizli', 'mersin', 'konya', 'isparta', 'ankara', 'izmir', 'burdur']],
        ['Yusuf', 'Aslan', 'konya', ['ankara', 'antalya', 'istanbul', 'aksaray', 'karaman', 'kayseri', 'izmir']],
        ['İbrahim', 'Güneş', 'adana', ['mersin', 'gaziantep', 'hatay', 'osmaniye', 'ankara', 'kayseri', 'istanbul']],
        ['Ömer', 'Bulut', 'gaziantep', ['adana', 'sanliurfa', 'hatay', 'kahramanmaras', 'malatya', 'diyarbakir', 'ankara']],
        ['Halil', 'Karaca', 'kayseri', ['ankara', 'nevsehir', 'sivas', 'adana', 'konya', 'kahramanmaras', 'istanbul']],
        ['Uğur', 'Tekin', 'eskisehir', ['istanbul', 'ankara', 'bursa', 'kutahya', 'afyonkarahisar', 'izmir', 'konya']],
        ['Fatih', 'Uçar', 'samsun', ['ankara', 'trabzon', 'ordu', 'amasya', 'corum', 'istanbul', 'sinop']],
        ['Kadir', 'Sarı', 'trabzon', ['samsun', 'rize', 'giresun', 'ordu', 'erzurum', 'ankara', 'gumushane']],
        ['Gökhan', 'Işık', 'mersin', ['adana', 'antalya', 'konya', 'gaziantep', 'karaman', 'ankara', 'hatay']],
        ['Erkan', 'Taş', 'denizli', ['izmir', 'antalya', 'aydin', 'mugla', 'afyonkarahisar', 'burdur', 'istanbul']],
        ['Sinan', 'Kaplan', 'kocaeli', ['istanbul', 'sakarya', 'bursa', 'ankara', 'bolu', 'duzce', 'eskisehir']],
        ['Recep', 'Yalçın', 'diyarbakir', ['gaziantep', 'sanliurfa', 'mardin', 'batman', 'elazig', 'malatya', 'ankara']],
    ];

    /** Vehicle features drawn from (all valid UpsertVehicleRequest keys). */
    private const FEATURE_SETS = [
        ['ac', 'music_allowed', 'luggage_large'],
        ['ac', 'luggage_large'],
        ['ac', 'music_allowed', 'wifi'],
        ['ac', 'pets_allowed', 'luggage_large'],
        ['ac', 'music_allowed'],
        ['ac'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $created = 0;
            foreach (self::DRIVERS as $i => $row) {
                $driver = $this->seedDriver($i, $row);
                $created += $this->seedTrips($i, $driver, $row[2], $row[3]);
            }
            $this->command?->info('✓ Showcase: '.count(self::DRIVERS)." drivers, {$created} new trips");
        });
    }

    /**
     * @param  array{0: string, 1: string, 2: string, 3: list<string>}  $row
     */
    private function seedDriver(int $i, array $row): User
    {
        [$first, $last, $home] = $row;
        $email = self::slug($first).'.'.self::slug($last).'@'.self::EMAIL_DOMAIN;

        /** @var User $user */
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'first_name' => $first,
                'last_name' => $last,
                'phone' => '+90533'.str_pad((string) (4100000 + $i), 7, '0', STR_PAD_LEFT),
                'password' => Hash::make(self::PASSWORD),
            ],
        );

        $user->forceFill([
            'first_name' => $first,
            'last_name' => $last,
            'account_type' => 'driver',
            'email_verified_at' => $user->email_verified_at ?? now(),
            'phone_verified_at' => $user->phone_verified_at ?? now(),
            // Portraits 1–6 belong to DemoUsersSeeder's men.
            'profile_photo_path' => SeedMedia::avatar(7 + $i),
        ])->save();

        [$make, $model, $color, $photo, $seats, $year] = self::VEHICLES[$i % count(self::VEHICLES)];
        $plate = TurkeyProvinces::all()[$home]['plate'];
        $letters = ['AB', 'KC', 'YD', 'TR', 'EM', 'HN', 'BS', 'GL'][$i % 8];

        $attributes = [
            'make' => $make,
            'model' => $model,
            'color' => $color,
            'plate_number' => sprintf('%02d %s %03d', $plate, $letters, 120 + $i * 37 % 800),
            'seat_count' => $seats,
            'year' => $year,
            'features' => self::FEATURE_SETS[$i % count(self::FEATURE_SETS)],
        ];
        /** @var Vehicle $vehicle */
        $vehicle = Vehicle::firstOrCreate(['user_id' => $user->id], $attributes);
        $vehicle->fill($attributes)->save();

        $path = SeedMedia::vehicle($photo);
        VehiclePhoto::query()->where('vehicle_id', $vehicle->id)->where('path', 'like', 'seed/%')
            ->where('path', '!=', $path)->delete();
        VehiclePhoto::firstOrCreate(['vehicle_id' => $vehicle->id, 'kind' => VehiclePhoto::KIND_EXTERIOR, 'path' => $path]);

        return $user;
    }

    /**
     * Seven outbound + return pairs over the next 14 days.
     *
     * @param  list<string>  $destinations
     */
    private function seedTrips(int $i, User $driver, string $home, array $destinations): int
    {
        // Keep trips someone already booked; regenerate the rest.
        Trip::query()
            ->where('driver_id', $driver->id)
            ->whereNotIn('id', SeatRequest::query()->select('trip_id'))
            ->delete();

        $seatCount = (int) $driver->vehicle?->seat_count ?: 4;
        $features = array_values(array_diff((array) $driver->vehicle?->features, ['women_only']));
        $created = 0;

        foreach ($destinations as $k => $destination) {
            $day = $k * 2 + ($i + $k) % 2;
            $outSlot = self::SLOTS[($i * 3 + $k) % count(self::SLOTS)];
            $backSlot = self::SLOTS[($i * 5 + $k + 2) % count(self::SLOTS)];

            foreach ([[$home, $destination, $day, $outSlot], [$destination, $home, $day + 1, $backSlot]] as $j => [$from, $to, $d, $slot]) {
                $departure = self::departure($d, $slot[0], $slot[1]);
                if ($departure->lessThan(now()->addHours(2))) {
                    $departure->addDay();
                }

                $exists = Trip::query()->where('driver_id', $driver->id)
                    ->where('origin_city', $from)->where('destination_city', $to)
                    ->whereBetween('departure_at', [$departure->copy()->subHours(12), $departure->copy()->addHours(12)])
                    ->exists();
                if ($exists) {
                    continue;
                }

                $trip = new Trip([
                    'driver_id' => $driver->id,
                    'origin_city' => $from,
                    'origin_area' => self::area($from, $i + $k + $j),
                    'destination_city' => $to,
                    'destination_area' => self::area($to, $i + $k + $j + 1),
                    'departure_at' => $departure,
                    'available_seats' => 1 + ($i + $k * 2 + $j) % $seatCount,
                    'price' => self::price($from, $to),
                    'currency' => Trip::CURRENCY_TRY,
                    'features' => $features,
                    'is_women_only' => false,
                ]);
                $trip->forceFill(['status' => Trip::STATUS_PUBLISHED])->save();
                $created++;
            }
        }

        return $created;
    }

    /** A Turkish wall-clock departure, $day days from today, in the app timezone. */
    public static function departure(int $day, int $hour, int $minute = 0): Carbon
    {
        return Carbon::today('Europe/Istanbul')->addDays($day)->setTime($hour, $minute)
            ->setTimezone(config('app.timezone'));
    }

    /** Per-seat price in whole lira: ~1.5 ₺ per road km, rounded to 25, min 150. */
    public static function price(string $from, string $to): int
    {
        $a = TurkeyProvinces::all()[$from];
        $b = TurkeyProvinces::all()[$to];
        $rad = M_PI / 180;
        $h = sin(($b['lat'] - $a['lat']) * $rad / 2) ** 2
            + cos($a['lat'] * $rad) * cos($b['lat'] * $rad) * sin(($b['lng'] - $a['lng']) * $rad / 2) ** 2;
        $roadKm = 6371 * 2 * asin(min(1.0, sqrt($h))) * 1.3;

        return max(150, (int) (round($roadKm * 1.5 / 25) * 25));
    }

    private static function area(string $province, int $n): string
    {
        $areas = self::AREAS[$province] ?? ['Merkez', 'Otogar'];

        return $areas[$n % count($areas)];
    }

    public static function slug(string $name): string
    {
        return strtr(mb_strtolower($name), ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'i̇' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u']);
    }
}
