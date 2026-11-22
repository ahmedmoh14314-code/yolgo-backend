<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePhoto;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds 3 drivers (2 men + 1 woman) and 6 riders (4 men + 2 women).
 * All verified. Password for every seeded user is "password123".
 * Men get a bundled portrait, women none (see SeedMedia); every vehicle
 * gets a real photo of its model.
 *
 * The female driver runs women-only trips; the two female riders are
 * the only ones who can book them. This mirrors the trust rules in
 * SeatRequestService.
 *
 * Idempotent — safe to re-run.
 */
final class DemoUsersSeeder extends Seeder
{
    public const PASSWORD = 'password123';

    public function run(): void
    {
        $this->seedDrivers();
        $this->seedRiders();
    }

    /**
     * @return array<int, array{first_name: string, last_name: string, email: string, phone: string, city: string, avatar: int|null, vehicle: array<string, mixed>, photo: string}>
     */
    private function driverData(): array
    {
        return [
            [
                'first_name' => 'Mehmet',
                'last_name' => 'Yılmaz',
                'email' => 'mehmet.driver@demo.test',
                'avatar' => 1,
                'phone' => '+905311000001',
                'city' => 'istanbul',
                'vehicle' => [
                    'make' => 'Toyota',
                    'model' => 'Corolla',
                    'color' => 'White',
                    'plate_number' => '34 ABC 123',
                    'seat_count' => 4,
                    'year' => 2020,
                    'features' => ['ac', 'music_allowed', 'luggage_large'],
                ],
                'photo' => 'toyota-corolla-e210-1.jpg',
            ],
            [
                'first_name' => 'Ahmet',
                'last_name' => 'Kaya',
                'email' => 'ahmet.driver@demo.test',
                'avatar' => 2,
                'phone' => '+905311000002',
                'city' => 'ankara',
                'vehicle' => [
                    'make' => 'Hyundai',
                    'model' => 'i20',
                    'color' => 'White',
                    'plate_number' => '06 DEF 789',
                    'seat_count' => 4,
                    'year' => 2021,
                    'features' => ['ac', 'luggage_large'],
                ],
                'photo' => 'hyundai-i20-2020-2.jpg',
            ],
            [
                'first_name' => 'Ayşe',
                'last_name' => 'Demir',
                'email' => 'ayse.driver@demo.test',
                'avatar' => null,
                'phone' => '+905311000003',
                'city' => 'istanbul',
                'vehicle' => [
                    'make' => 'Renault',
                    'model' => 'Clio',
                    'color' => 'Orange',
                    'plate_number' => '34 KLM 234',
                    'seat_count' => 3,
                    'year' => 2022,
                    'features' => ['ac', 'women_only', 'music_allowed'],
                ],
                'photo' => 'renault-clio-v-1.jpg',
            ],
        ];
    }

    /**
     * @return array<int, array{first_name: string, last_name: string, email: string, phone: string, city: string, avatar: int|null}>
     */
    private function riderData(): array
    {
        return [
            ['first_name' => 'Emre', 'last_name' => 'Şahin', 'email' => 'emre.rider@demo.test', 'phone' => '+905322000001', 'city' => 'istanbul', 'avatar' => 3],
            ['first_name' => 'Can', 'last_name' => 'Çelik', 'email' => 'can.rider@demo.test', 'phone' => '+905322000002', 'city' => 'ankara', 'avatar' => 4],
            ['first_name' => 'Burak', 'last_name' => 'Öztürk', 'email' => 'burak.rider@demo.test', 'phone' => '+905322000003', 'city' => 'bursa', 'avatar' => 5],
            ['first_name' => 'Murat', 'last_name' => 'Arslan', 'email' => 'murat.rider@demo.test', 'phone' => '+905322000004', 'city' => 'antalya', 'avatar' => 6],
            ['first_name' => 'Elif', 'last_name' => 'Aydın', 'email' => 'elif.rider@demo.test', 'phone' => '+905322000005', 'city' => 'istanbul', 'avatar' => null],
            ['first_name' => 'Zeynep', 'last_name' => 'Aksoy', 'email' => 'zeynep.rider@demo.test', 'phone' => '+905322000006', 'city' => 'ankara', 'avatar' => null],
        ];
    }

    private function seedDrivers(): void
    {
        foreach ($this->driverData() as $d) {
            /** @var User $user */
            $user = User::firstOrCreate(
                ['email' => $d['email']],
                [
                    'first_name' => $d['first_name'],
                    'last_name' => $d['last_name'],
                    'phone' => $d['phone'],
                    'password' => Hash::make(self::PASSWORD),
                ],
            );

            $user->forceFill([
                'first_name' => $d['first_name'],
                'last_name' => $d['last_name'],
                'account_type' => 'driver',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'profile_photo_path' => $d['avatar'] !== null ? SeedMedia::avatar($d['avatar']) : null,
            ])->save();

            /** @var Vehicle $vehicle */
            $vehicle = Vehicle::firstOrCreate(
                ['user_id' => $user->id],
                $d['vehicle'],
            );
            $vehicle->fill($d['vehicle'])->save();

            $this->ensureVehiclePhoto($vehicle->id, SeedMedia::vehicle($d['photo']));
        }

        $this->command?->info('✓ Seeded 3 drivers (2 male + 1 female) with vehicles + photos');
    }

    private function seedRiders(): void
    {
        foreach ($this->riderData() as $r) {
            /** @var User $user */
            $user = User::firstOrCreate(
                ['email' => $r['email']],
                [
                    'first_name' => $r['first_name'],
                    'last_name' => $r['last_name'],
                    'phone' => $r['phone'],
                    'password' => Hash::make(self::PASSWORD),
                ],
            );

            $user->forceFill([
                'first_name' => $r['first_name'],
                'last_name' => $r['last_name'],
                'account_type' => 'rider',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'profile_photo_path' => $r['avatar'] !== null ? SeedMedia::avatar($r['avatar']) : null,
            ])->save();
        }

        $this->command?->info('✓ Seeded 6 riders (4 male + 2 female)');
    }

    /**
     * One exterior photo per demo vehicle. Older runs pointed at seed paths
     * that were never shipped; those rows are replaced.
     */
    private function ensureVehiclePhoto(int $vehicleId, string $path): void
    {
        VehiclePhoto::query()
            ->where('vehicle_id', $vehicleId)
            ->where('path', 'like', 'seed/%')
            ->where('path', '!=', $path)
            ->delete();

        VehiclePhoto::firstOrCreate(
            ['vehicle_id' => $vehicleId, 'kind' => VehiclePhoto::KIND_EXTERIOR, 'path' => $path],
        );
    }
}
