<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Seeds a realistic, testable dataset:
 *   - 2 published mixed trips (Ahmad, Mohammad) with pending + accepted requests
 *   - 2 published women-only trips (Fatima) — only Sara / Layla can book
 *   - 1 full trip (to test the "ممتلئة" state)
 *   - 1 in_progress trip (to test start → complete)
 *   - 1 completed trip (to test the archived state + ratings later)
 *   - 1 cancelled trip (to test cancellation-side messaging)
 *   - Chat messages only on accepted bookings (matches ContactService rules)
 *
 * Idempotent — each trip/request is keyed on (driver, route, departure bucket).
 */
final class DemoTripsSeeder extends Seeder
{
    /** @var array<string, User> */
    private array $drivers = [];

    /** @var array<string, User> */
    private array $riders = [];

    public function run(): void
    {
        if (! $this->loadDemoUsers()) {
            $this->command->warn('⚠ DemoUsersSeeder must run before DemoTripsSeeder — skipping.');

            return;
        }

        $this->seedTrips();
        $this->seedRequestsAndMessages();
    }

    private function loadDemoUsers(): bool
    {
        $emails = [
            'ahmad' => 'ahmad.driver@demo.test',
            'mohammad' => 'mohammad.driver@demo.test',
            'fatima' => 'fatima.driver@demo.test',
            'hasan' => 'hasan.rider@demo.test',
            'omar' => 'omar.rider@demo.test',
            'khaled' => 'khaled.rider@demo.test',
            'abdulrahman' => 'abdulrahman.rider@demo.test',
            'sara' => 'sara.rider@demo.test',
            'layla' => 'layla.rider@demo.test',
        ];

        foreach ($emails as $key => $email) {
            $user = User::where('email', $email)->first();
            if ($user === null) {
                return false;
            }
            if ($user->account_type === 'driver') {
                $this->drivers[$key] = $user;
            } else {
                $this->riders[$key] = $user;
            }
        }

        return true;
    }

    private function seedTrips(): void
    {
        $trips = [
            // --- Published mixed trips ---
            ['ahmad',    'دمشق', 'المزة',      'حلب',   'الحمدانية',   '+3 hours',         4, 65000, false, ['ac', 'music_allowed'],             Trip::STATUS_PUBLISHED, 'رحلة مريحة، وصول قبل المساء إن شاء الله.'],
            ['mohammad', 'حلب',  'الجميلية',   'دمشق',  'أبو رمانة',   '+1 day 8 hours',   3, 70000, false, ['ac', 'luggage_large'],             Trip::STATUS_PUBLISHED, null],

            // --- Published women-only trips (Fatima) ---
            ['fatima',   'دمشق', 'الميدان',    'حمص',   'كرم الزيتون', '+1 day 15 hours',  3, 45000, true,  ['ac', 'women_only'],                Trip::STATUS_PUBLISHED, 'رحلة للنساء فقط.'],
            ['fatima',   'دمشق', 'المالكي',    'اللاذقية', 'الأمريكان', '+2 days 12 hours', 3, 55000, true,  ['ac', 'women_only'],               Trip::STATUS_PUBLISHED, 'رحلة للنساء فقط — انطلاق صباحاً.'],

            // --- Full trip (0 seats left) ---
            ['ahmad',    'دمشق', 'كفرسوسة',    'حلب',   'السبيل',      '+1 day 9 hours',   0, 65000, false, ['ac'],                              Trip::STATUS_FULL, 'ممتلئة — الحجز مغلق.'],

            // --- In-progress trip (already departed) ---
            ['mohammad', 'حلب',  'الحمدانية',  'حمص',   'الإنشاءات',   '-30 minutes',      2, 55000, false, ['ac'],                              Trip::STATUS_IN_PROGRESS, null],

            // --- Completed trip (past) ---
            ['ahmad',    'دمشق', 'أبو رمانة',  'حمص',   'الوعر',       '-3 days',          3, 60000, false, ['ac'],                              Trip::STATUS_COMPLETED, null],

            // --- Cancelled trip ---
            ['mohammad', 'حلب',  'السليمانية', 'اللاذقية', 'الرمل',      '+1 day 14 hours',  4, 50000, false, ['ac'],                              Trip::STATUS_CANCELLED, 'اعتذر السائق عن الرحلة.'],
        ];

        $inserted = 0;
        foreach ($trips as [$driverKey, $originCity, $originArea, $destCity, $destArea, $departureOffset, $seats, $price, $isWomenOnly, $features, $status, $notes]) {
            $driver = $this->drivers[$driverKey];
            $departureAt = Carbon::parse($departureOffset);

            $existing = Trip::where('driver_id', $driver->id)
                ->where('origin_city', $originCity)
                ->where('destination_city', $destCity)
                ->whereBetween('departure_at', [$departureAt->copy()->subMinutes(5), $departureAt->copy()->addMinutes(5)])
                ->first();

            if ($existing !== null) {
                continue;
            }

            $trip = new Trip([
                'driver_id' => $driver->id,
                'origin_city' => $originCity,
                'origin_area' => $originArea,
                'destination_city' => $destCity,
                'destination_area' => $destArea,
                'departure_at' => $departureAt,
                'available_seats' => $seats,
                'price' => $price,
                'currency' => 'SYP',
                'notes' => $notes,
                'features' => $features,
                'is_women_only' => $isWomenOnly,
            ]);
            $trip->forceFill(['status' => $status])->save();
            $inserted++;
        }

        $this->command->info("✓ Seeded {$inserted} trips");
    }

    private function seedRequestsAndMessages(): void
    {
        $plan = [
            // Ahmad's دمشق→حلب in 3h: 2 pending (driver can test accept/reject).
            'ahmad|دمشق|حلب|+3 hours' => [
                'hasan' => ['seats' => 1, 'status' => SeatRequest::STATUS_PENDING, 'messages' => []],
                'omar' => ['seats' => 2, 'status' => SeatRequest::STATUS_PENDING, 'messages' => []],
            ],
            // Mohammad's حلب→دمشق: 1 accepted (rider can test ActiveTrip + contact unlock + chat).
            'mohammad|حلب|دمشق|+1 day 8 hours' => [
                'khaled' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => [
                    ['sender' => 'khaled',   'body' => 'مرحباً، حابب أتأكد من نقطة الانطلاق.'],
                    ['sender' => 'mohammad', 'body' => 'أهلاً، الانطلاق من كراج الجميلية الساعة 8 صباحاً.'],
                    ['sender' => 'khaled',   'body' => 'تمام، شكراً لك.'],
                ]],
                'abdulrahman' => ['seats' => 1, 'status' => SeatRequest::STATUS_PENDING, 'messages' => []],
            ],
            // Fatima's women-only trip: Sara accepted, Layla pending (test women-only flow + accept).
            'fatima|دمشق|حمص|+1 day 15 hours' => [
                'sara' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => [
                    ['sender' => 'sara',   'body' => 'السلام عليكم، وصلني تأكيد الحجز.'],
                    ['sender' => 'fatima', 'body' => 'وعليكم السلام، أهلاً بك. رحلة موفقة مقدماً.'],
                ]],
                'layla' => ['seats' => 1, 'status' => SeatRequest::STATUS_PENDING, 'messages' => []],
            ],
            // Ahmad's full trip: 3 accepted (already counted in available_seats=0).
            'ahmad|دمشق|حلب|+1 day 9 hours' => [
                'hasan' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => []],
                'omar' => ['seats' => 2, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => []],
                'khaled' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => []],
            ],
            // Completed trip archive entry.
            'ahmad|دمشق|حمص|-3 days' => [
                'hasan' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => []],
            ],
            // Mohammad's in-progress trip: 1 accepted (driver can test complete flow).
            'mohammad|حلب|حمص|-30 minutes' => [
                'abdulrahman' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => []],
            ],
            // Cancelled trip — 1 accepted rider was notified.
            'mohammad|حلب|اللاذقية|+1 day 14 hours' => [
                'khaled' => ['seats' => 1, 'status' => SeatRequest::STATUS_CANCELLED, 'messages' => []],
            ],
        ];

        $requestsInserted = 0;
        $messagesInserted = 0;

        foreach ($plan as $tripKey => $riders) {
            $trip = $this->findTripByKey($tripKey);
            if ($trip === null) {
                continue;
            }

            foreach ($riders as $riderKey => $config) {
                $rider = $this->riders[$riderKey];

                /** @var SeatRequest $request */
                $request = SeatRequest::firstOrCreate(
                    ['user_id' => $rider->id, 'trip_id' => $trip->id],
                    ['seats_count' => $config['seats']],
                );
                $request->forceFill([
                    'status' => $config['status'],
                    'seats_count' => $config['seats'],
                ])->save();
                $requestsInserted++;

                if ($config['status'] === SeatRequest::STATUS_ACCEPTED && ! empty($config['messages'])) {
                    if ($request->messages()->count() === 0) {
                        foreach ($config['messages'] as $msg) {
                            $sender = $this->drivers[$msg['sender']] ?? $this->riders[$msg['sender']];
                            Message::create([
                                'seat_request_id' => $request->id,
                                'sender_id' => $sender->id,
                                'body' => $msg['body'],
                            ]);
                            $messagesInserted++;
                        }
                    }
                }
            }
        }

        $this->command->info("✓ Seeded {$requestsInserted} seat requests, {$messagesInserted} messages");
    }

    private function findTripByKey(string $key): ?Trip
    {
        [$driverKey, $origin, $destination, $departureOffset] = explode('|', $key);
        $driver = $this->drivers[$driverKey] ?? null;
        if ($driver === null) {
            return null;
        }

        $departureAt = Carbon::parse($departureOffset);

        return Trip::where('driver_id', $driver->id)
            ->where('origin_city', $origin)
            ->where('destination_city', $destination)
            ->whereBetween('departure_at', [$departureAt->copy()->subMinutes(5), $departureAt->copy()->addMinutes(5)])
            ->first();
    }
}
