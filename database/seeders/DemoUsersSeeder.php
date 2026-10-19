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
     * @return array<int, array{first_name: string, last_name: string, email: string, phone: string, city: string, vehicle: array<string, mixed>}>
     */
    private function driverData(): array
    {
        return [
            [
                'first_name' => 'أحمد',
                'last_name' => 'الدمشقي',
                'email' => 'ahmad.driver@demo.test',
                'phone' => '+963911000001',
                'city' => 'دمشق',
                'vehicle' => [
                    'make' => 'تويوتا',
                    'model' => 'كامري',
                    'color' => 'فضي',
                    'plate_number' => 'دمشق 123456',
                    'seat_count' => 4,
                    'year' => 2020,
                    'features' => ['ac', 'music_allowed', 'luggage_large'],
                ],
            ],
            [
                'first_name' => 'محمد',
                'last_name' => 'الحلبي',
                'email' => 'mohammad.driver@demo.test',
                'phone' => '+963911000002',
                'city' => 'حلب',
                'vehicle' => [
                    'make' => 'هيونداي',
                    'model' => 'سوناتا',
                    'color' => 'أبيض',
                    'plate_number' => 'حلب 789012',
                    'seat_count' => 4,
                    'year' => 2021,
                    'features' => ['ac', 'luggage_large'],
                ],
            ],
            [
                'first_name' => 'فاطمة',
                'last_name' => 'السورية',
                'email' => 'fatima.driver@demo.test',
                'phone' => '+963911000003',
                'city' => 'دمشق',
                'vehicle' => [
                    'make' => 'كيا',
                    'model' => 'بيكانتو',
                    'color' => 'زهري',
                    'plate_number' => 'دمشق 234567',
                    'seat_count' => 3,
                    'year' => 2022,
                    'features' => ['ac', 'women_only', 'music_allowed'],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array{first_name: string, last_name: string, email: string, phone: string, city: string}>
     */
    private function riderData(): array
    {
        return [
            ['first_name' => 'حسن', 'last_name' => 'محمود', 'email' => 'hasan.rider@demo.test', 'phone' => '+963922000001', 'city' => 'دمشق'],
            ['first_name' => 'عمر', 'last_name' => 'الأسعد', 'email' => 'omar.rider@demo.test', 'phone' => '+963922000002', 'city' => 'حلب'],
            ['first_name' => 'خالد', 'last_name' => 'عيسى', 'email' => 'khaled.rider@demo.test', 'phone' => '+963922000003', 'city' => 'حمص'],
            ['first_name' => 'عبدالرحمن', 'last_name' => 'ديب', 'email' => 'abdulrahman.rider@demo.test', 'phone' => '+963922000004', 'city' => 'طرطوس'],
            ['first_name' => 'سارة', 'last_name' => 'العلي', 'email' => 'sara.rider@demo.test', 'phone' => '+963922000005', 'city' => 'دمشق'],
            ['first_name' => 'ليلى', 'last_name' => 'أحمد', 'email' => 'layla.rider@demo.test', 'phone' => '+963922000006', 'city' => 'حلب'],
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
                'account_type' => 'driver',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'profile_photo_path' => 'seed/avatars/'.$user->id.'.jpg',
            ])->save();

            /** @var Vehicle $vehicle */
            $vehicle = Vehicle::firstOrCreate(
                ['user_id' => $user->id],
                $d['vehicle'],
            );
            $vehicle->fill($d['vehicle'])->save();

            $this->ensureVehiclePhoto($vehicle->id, VehiclePhoto::KIND_EXTERIOR, 'seed/vehicles/'.$vehicle->id.'-exterior.jpg');
            $this->ensureVehiclePhoto($vehicle->id, VehiclePhoto::KIND_INTERIOR, 'seed/vehicles/'.$vehicle->id.'-interior.jpg');
        }

        $this->command->info('✓ Seeded 3 drivers (2 male + 1 female) with vehicles + photos');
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
                'account_type' => 'rider',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'profile_photo_path' => 'seed/avatars/'.$user->id.'.jpg',
            ])->save();
        }

        $this->command->info('✓ Seeded 6 riders (4 male + 2 female)');
    }

    private function ensureVehiclePhoto(int $vehicleId, string $kind, string $path): void
    {
        VehiclePhoto::firstOrCreate(
            ['vehicle_id' => $vehicleId, 'kind' => $kind, 'path' => $path],
        );
    }
}
