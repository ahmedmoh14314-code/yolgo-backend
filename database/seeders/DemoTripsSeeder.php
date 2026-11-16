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
 *   - 2 published mixed trips (Mehmet, Ahmet) with pending + accepted requests
 *   - 2 published women-only trips (Ayşe) — only Elif / Zeynep can book
 *   - 1 full trip (to test the "Full" state)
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
            'mehmet' => 'mehmet.driver@demo.test',
            'ahmet' => 'ahmet.driver@demo.test',
            'ayse' => 'ayse.driver@demo.test',
            'emre' => 'emre.rider@demo.test',
            'can' => 'can.rider@demo.test',
            'burak' => 'burak.rider@demo.test',
            'murat' => 'murat.rider@demo.test',
            'elif' => 'elif.rider@demo.test',
            'zeynep' => 'zeynep.rider@demo.test',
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
            ['mehmet', 'istanbul', 'Kadıköy',   'ankara',   'Kızılay',     '+3 hours',         4, 550, false, ['ac', 'music_allowed'], Trip::STATUS_PUBLISHED, 'Comfortable ride, arriving before evening.'],
            ['ahmet',  'ankara',   'Çankaya',   'istanbul', 'Beşiktaş',    '+1 day 8 hours',   3, 600, false, ['ac', 'luggage_large'], Trip::STATUS_PUBLISHED, null],

            // --- Published women-only trips (Ayşe) ---
            ['ayse',   'istanbul', 'Üsküdar',   'bursa',    'Nilüfer',     '+1 day 15 hours',  3, 350, true,  ['ac', 'women_only'], Trip::STATUS_PUBLISHED, 'Women-only trip.'],
            ['ayse',   'istanbul', 'Şişli',     'izmir',    'Alsancak',    '+2 days 12 hours', 3, 450, true,  ['ac', 'women_only'], Trip::STATUS_PUBLISHED, 'Women-only trip — morning departure.'],

            // --- Full trip (0 seats left) ---
            ['mehmet', 'istanbul', 'Bakırköy',  'ankara',   'Yenimahalle', '+1 day 9 hours',   0, 550, false, ['ac'], Trip::STATUS_FULL, 'Full — booking closed.'],

            // --- In-progress trip (already departed) ---
            ['ahmet',  'ankara',   'Keçiören',  'bursa',    'Osmangazi',   '-30 minutes',      2, 450, false, ['ac'], Trip::STATUS_IN_PROGRESS, null],

            // --- Completed trip (past) ---
            ['mehmet', 'istanbul', 'Kadıköy',   'bursa',    'Yıldırım',    '-3 days',          3, 500, false, ['ac'], Trip::STATUS_COMPLETED, null],

            // --- Cancelled trip ---
            ['ahmet',  'ankara',   'Bahçelievler', 'izmir', 'Karşıyaka',  '+1 day 14 hours',  4, 400, false, ['ac'], Trip::STATUS_CANCELLED, 'The driver had to cancel this trip.'],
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
                'currency' => Trip::CURRENCY_TRY,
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
            // Mehmet's istanbul→ankara in 3h: 2 pending (driver can test accept/reject).
            'mehmet|istanbul|ankara|+3 hours' => [
                'emre' => ['seats' => 1, 'status' => SeatRequest::STATUS_PENDING, 'messages' => []],
                'can' => ['seats' => 2, 'status' => SeatRequest::STATUS_PENDING, 'messages' => []],
            ],
            // Ahmet's ankara→istanbul: 1 accepted (rider can test ActiveTrip + contact unlock + chat).
            'ahmet|ankara|istanbul|+1 day 8 hours' => [
                'burak' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => [
                    ['sender' => 'burak',   'body' => 'Hi, I would like to confirm the pick-up point.'],
                    ['sender' => 'ahmet', 'body' => 'Hi! We leave from the AŞTİ bus terminal at 8 am.'],
                    ['sender' => 'burak',   'body' => 'Great, thank you.'],
                ]],
                'murat' => ['seats' => 1, 'status' => SeatRequest::STATUS_PENDING, 'messages' => []],
            ],
            // Ayşe's women-only trip: Elif accepted, Zeynep pending (test women-only flow + accept).
            'ayse|istanbul|bursa|+1 day 15 hours' => [
                'elif' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => [
                    ['sender' => 'elif',   'body' => 'Hello, I got the booking confirmation.'],
                    ['sender' => 'ayse', 'body' => 'Welcome aboard, see you on the day!'],
                ]],
                'zeynep' => ['seats' => 1, 'status' => SeatRequest::STATUS_PENDING, 'messages' => []],
            ],
            // Mehmet's full trip: 3 accepted (already counted in available_seats=0).
            'mehmet|istanbul|ankara|+1 day 9 hours' => [
                'emre' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => []],
                'can' => ['seats' => 2, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => []],
                'burak' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => []],
            ],
            // Completed trip archive entry.
            'mehmet|istanbul|bursa|-3 days' => [
                'emre' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => []],
            ],
            // Ahmet's in-progress trip: 1 accepted (driver can test complete flow).
            'ahmet|ankara|bursa|-30 minutes' => [
                'murat' => ['seats' => 1, 'status' => SeatRequest::STATUS_ACCEPTED, 'messages' => []],
            ],
            // Cancelled trip — 1 accepted rider was notified.
            'ahmet|ankara|izmir|+1 day 14 hours' => [
                'burak' => ['seats' => 1, 'status' => SeatRequest::STATUS_CANCELLED, 'messages' => []],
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
