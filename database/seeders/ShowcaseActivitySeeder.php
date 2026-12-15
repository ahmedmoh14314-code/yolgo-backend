<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DriverRating;
use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Fills the showcase drivers' trips with activity for demos:
 *
 *   - refreshes the upcoming trips (runs ShowcaseSeeder);
 *   - 24 riders, men only and without a photo (the app shows initials);
 *   - 3 completed trips per driver with passengers, ratings and comments;
 *   - bookings on upcoming trips: accepted with a chat, or pending;
 *   - scripted trips for the demo logins (Mehmet, Ahmet, Emre, ...), when
 *     DemoUsersSeeder has run.
 *
 * Re-runnable: it replaces its own data relative to now. Bookings made by any
 * other account on these trips are kept. Password: "password123".
 */
final class ShowcaseActivitySeeder extends Seeder
{
    public const RIDER_DOMAIN = 'rider.yolgo.demo';

    /** Marks the scripted trips of the demo logins, so a re-run finds them. */
    public const DEMO_NOTE = 'Zamanında yola çıkıyoruz, lütfen 10 dakika önce buluşma noktasında olun.';

    /** @var list<array{0: string, 1: string}> */
    private const RIDERS = [
        ['Berk', 'Arslan'], ['Kaan', 'Öztürk'], ['Emir', 'Çelik'], ['Tuna', 'Korkmaz'],
        ['Alper', 'Yavuz'], ['Furkan', 'Acar'], ['Batuhan', 'Şen'], ['Mert', 'Güler'],
        ['Ozan', 'Keskin'], ['Yiğit', 'Duman'], ['Taner', 'Bozkurt'], ['Levent', 'Turan'],
        ['Cihan', 'Özkan'], ['Enes', 'Bayram'], ['Koray', 'Ateş'], ['Süleyman', 'Uysal'],
        ['Doruk', 'Ünal'], ['Ramazan', 'Coşkun'], ['Orhan', 'Balcı'], ['Murathan', 'Gündüz'],
        ['Serdar', 'Akın'], ['Bilal', 'Toprak'], ['Engin', 'Sezer'], ['Ferhat', 'Durmaz'],
    ];

    /** @var list<array{0: int, 1: string|null}> */
    private const RATINGS = [
        [5, 'Çok rahat bir yolculuktu, teşekkürler.'],
        [5, 'Tam zamanında geldi, güvenli sürüş.'],
        [4, 'Araç temizdi, sohbet güzeldi.'],
        [5, null],
        [5, 'Kesinlikle tavsiye ederim.'],
        [4, 'Biraz geç çıktık ama yolculuk iyiydi.'],
        [5, 'Nazik ve dikkatli bir sürücü.'],
        [3, 'Yolculuk fena değildi, mola sayısı azdı.'],
        [5, 'Bagaj için yardımcı oldu, sağ olsun.'],
        [4, null],
        [5, 'Araç konforlu, müzik seçimi harika.'],
    ];

    /** Chats: lines alternate rider, driver, rider, ... @var list<list<string>> */
    private const CHATS = [
        ['Merhaba, buluşma noktası tam olarak neresi?', 'Merhaba, ana girişin önünde bekliyor olacağım.', 'Tamamdır, teşekkürler.'],
        ['Selam, bir büyük bavulum var, sorun olur mu?', 'Sorun değil, bagajda yer var.', 'Harika, görüşürüz.'],
        ['Merhaba, yolda mola verecek miyiz?', 'Evet, yarı yolda 15 dakika mola veririz.'],
        ['İyi günler, tam saatinde mi çıkıyoruz?', 'Evet, 10 dakika önce gelirseniz iyi olur.', 'Tamam, orada olurum.', 'Görüşmek üzere!'],
    ];

    /** @var array<string, true> "userId|date" of days a rider already travels. */
    private array $busy = [];

    private int $cursor = 0;

    public function run(): void
    {
        DB::transaction(function (): void {
            $riders = $this->seedRiders();
            $this->clearPrevious($riders);
            $this->call(ShowcaseSeeder::class);

            $this->busy = [];
            $this->cursor = 0;
            $drivers = User::query()->where('email', 'like', '%@'.ShowcaseSeeder::EMAIL_DOMAIN)->orderBy('id')->get();
            foreach ($drivers as $i => $driver) {
                $this->seedHistory($i, $driver, $riders);
                $this->seedBookings($i, $driver, $riders);
            }
            $this->seedDemoLogins();
        });

        $this->command?->info('✓ Showcase activity: '.count(self::RIDERS).' riders, '.DriverRating::count().' ratings, '
            .SeatRequest::count().' bookings, '.Message::count().' messages in total');
    }

    /** @return list<User> */
    private function seedRiders(): array
    {
        $riders = [];
        foreach (self::RIDERS as $i => [$first, $last]) {
            $user = User::firstOrCreate(
                ['email' => ShowcaseSeeder::slug($first).'.'.ShowcaseSeeder::slug($last).'@'.self::RIDER_DOMAIN],
                [
                    'first_name' => $first,
                    'last_name' => $last,
                    'phone' => '+90534'.(4200000 + $i),
                    'password' => Hash::make(ShowcaseSeeder::PASSWORD),
                ],
            );
            $user->forceFill([
                'account_type' => 'rider',
                'email_verified_at' => $user->email_verified_at ?? now(),
                'phone_verified_at' => $user->phone_verified_at ?? now(),
            ])->save();
            $riders[] = $user;
        }

        return $riders;
    }

    /**
     * Remove what an earlier run created. Deleting a booking cascades to its
     * messages and rating; trips left without bookings go with ShowcaseSeeder.
     *
     * @param  list<User>  $riders
     */
    private function clearPrevious(array $riders): void
    {
        $riderIds = array_map(fn (User $u): int => $u->id, $riders);
        $driverIds = User::query()->where('email', 'like', '%@'.ShowcaseSeeder::EMAIL_DOMAIN)->pluck('id');

        $requests = SeatRequest::query()->with('trip')->whereIn('user_id', $riderIds)
            ->whereHas('trip', fn ($q) => $q->whereIn('driver_id', $driverIds))->get();
        foreach ($requests as $request) {
            // Give the seats back, in case another account keeps the trip alive.
            if ($request->status === SeatRequest::STATUS_ACCEPTED) {
                Trip::query()->whereKey($request->trip_id)->increment('available_seats', $request->seats_count);
                Trip::query()->whereKey($request->trip_id)->where('status', Trip::STATUS_FULL)
                    ->update(['status' => Trip::STATUS_PUBLISHED]);
            }
            $request->delete();
        }

        $demo = $this->demoUsers();
        Trip::query()
            ->whereIn('driver_id', array_map(fn (User $u): int => $u->id, $demo))
            ->where('notes', self::DEMO_NOTE)
            ->whereDoesntHave('seatRequests', fn ($q) => $q->whereNotIn('user_id', array_map(fn (User $u): int => $u->id, $demo)))
            ->delete();
    }

    /**
     * Three completed trips in the last three weeks, rated by most passengers.
     *
     * @param  list<User>  $riders
     */
    private function seedHistory(int $i, User $driver, array $riders): void
    {
        $templates = Trip::query()->where('driver_id', $driver->id)
            ->where('status', Trip::STATUS_PUBLISHED)->orderBy('id')->limit(3)->get();

        foreach ($templates as $k => $template) {
            $trip = $this->createTrip($driver, [
                'origin_city' => $template->origin_city,
                'origin_area' => $template->origin_area,
                'destination_city' => $template->destination_city,
                'destination_area' => $template->destination_area,
                'price' => $template->price,
                'features' => $template->features,
            ], ShowcaseSeeder::departure(-(3 + $k * 6 + $i % 6), 8 + ($i + $k) % 10), 4, Trip::STATUS_COMPLETED);

            for ($n = 0; $n < 1 + ($i + $k) % 3; $n++) {
                $rider = $this->freeRider($riders, $trip);
                if ($rider === null) {
                    break;
                }
                $request = $this->book($trip, $rider, SeatRequest::STATUS_ACCEPTED);
                if (($i + $k + $n) % 5 !== 4) {
                    [$stars, $comment] = self::RATINGS[($i * 3 + $k * 2 + $n) % count(self::RATINGS)];
                    $this->rate($request, $stars, $comment);
                }
            }
        }
    }

    /**
     * Bookings on three upcoming trips: two with an accepted rider and a chat,
     * one of those also with a pending request, and one pending only.
     *
     * @param  list<User>  $riders
     */
    private function seedBookings(int $i, User $driver, array $riders): void
    {
        // Two seats or more, so an accepted booking never empties the feed.
        $trips = Trip::query()->where('driver_id', $driver->id)
            ->where('status', Trip::STATUS_PUBLISHED)->where('available_seats', '>=', 2)
            ->where('departure_at', '>', now())
            ->orderBy('departure_at')->limit(3)->get();

        foreach ($trips as $k => $trip) {
            if ($k < 2 && ($rider = $this->freeRider($riders, $trip)) !== null) {
                $request = $this->book($trip, $rider, SeatRequest::STATUS_ACCEPTED);
                $this->chat($request, self::CHATS[($i + $k) % count(self::CHATS)]);
            }
            if ($k > 0 && ($rider = $this->freeRider($riders, $trip)) !== null) {
                $this->book($trip, $rider, SeatRequest::STATUS_PENDING);
            }
        }
    }

    /** Scripted trips so the demo logins have something on every screen. */
    private function seedDemoLogins(): void
    {
        $demo = $this->demoUsers();
        if (count($demo) < 6) {
            $this->command?->warn('⚠ Demo logins not found; run DemoUsersSeeder to include them.');

            return;
        }
        ['mehmet' => $mehmet, 'ahmet' => $ahmet, 'emre' => $emre, 'can' => $can, 'burak' => $burak, 'murat' => $murat] = $demo;

        // Upcoming: requests waiting for Mehmet, and an accepted one with a chat.
        $trip = $this->demoTrip($mehmet, 'istanbul', 'Kadıköy', 'ankara', 'Kızılay', 1, 10, 4);
        $this->book($trip, $can, SeatRequest::STATUS_PENDING);
        $this->book($trip, $murat, SeatRequest::STATUS_PENDING);
        $trip = $this->demoTrip($mehmet, 'istanbul', 'Beşiktaş', 'bursa', 'Nilüfer', 4, 14, 3);
        $this->chat($this->book($trip, $burak, SeatRequest::STATUS_ACCEPTED), self::CHATS[1]);

        // Upcoming: Emre travels with Ahmet and waits for an answer on another trip.
        $trip = $this->demoTrip($ahmet, 'ankara', 'Çankaya', 'istanbul', 'Kadıköy', 2, 9, 4);
        $this->chat($this->book($trip, $emre, SeatRequest::STATUS_ACCEPTED), self::CHATS[0]);
        $trip = $this->demoTrip($ahmet, 'ankara', 'Kızılay', 'eskisehir', 'Odunpazarı', 6, 17, 3);
        $this->book($trip, $emre, SeatRequest::STATUS_PENDING);

        // Past: rated trips, plus one Emre can still rate during the demo.
        $trip = $this->demoTrip($mehmet, 'istanbul', 'Kadıköy', 'izmir', 'Konak', -9, 9, 4, Trip::STATUS_COMPLETED);
        $this->rate($this->book($trip, $emre, SeatRequest::STATUS_ACCEPTED), 5, self::RATINGS[0][1]);
        $this->rate($this->book($trip, $can, SeatRequest::STATUS_ACCEPTED), 4, self::RATINGS[2][1]);
        $trip = $this->demoTrip($ahmet, 'ankara', 'Çankaya', 'konya', 'Selçuklu', -7, 11, 4, Trip::STATUS_COMPLETED);
        $this->rate($this->book($trip, $murat, SeatRequest::STATUS_ACCEPTED), 5, self::RATINGS[6][1]);
        $this->rate($this->book($trip, $burak, SeatRequest::STATUS_ACCEPTED), 5, self::RATINGS[1][1]);
        $trip = $this->demoTrip($mehmet, 'istanbul', 'Pendik', 'kocaeli', 'İzmit', -2, 16, 4, Trip::STATUS_COMPLETED);
        $this->book($trip, $emre, SeatRequest::STATUS_ACCEPTED);
    }

    /** @return array<string, User> the men among the demo logins, by key */
    private function demoUsers(): array
    {
        $emails = [
            'mehmet' => 'mehmet.driver@demo.test',
            'ahmet' => 'ahmet.driver@demo.test',
            'emre' => 'emre.rider@demo.test',
            'can' => 'can.rider@demo.test',
            'burak' => 'burak.rider@demo.test',
            'murat' => 'murat.rider@demo.test',
        ];
        $users = User::query()->whereIn('email', $emails)->get()->keyBy('email');

        return array_filter(array_map(fn (string $email): ?User => $users->get($email), $emails));
    }

    private function demoTrip(User $driver, string $from, string $fromArea, string $to, string $toArea, int $day, int $hour, int $seats, string $status = Trip::STATUS_PUBLISHED): Trip
    {
        return $this->createTrip($driver, [
            'origin_city' => $from,
            'origin_area' => $fromArea,
            'destination_city' => $to,
            'destination_area' => $toArea,
            'price' => ShowcaseSeeder::price($from, $to),
            'features' => ['ac', 'luggage_large'],
            'notes' => self::DEMO_NOTE,
        ], ShowcaseSeeder::departure($day, $hour), $seats, $status);
    }

    /** @param  array<string, mixed>  $attributes */
    private function createTrip(User $driver, array $attributes, Carbon $departure, int $seats, string $status): Trip
    {
        $trip = new Trip($attributes + [
            'driver_id' => $driver->id,
            'departure_at' => $departure,
            'available_seats' => $seats,
            'currency' => Trip::CURRENCY_TRY,
            'is_women_only' => false,
        ]);
        $created = $departure->isPast() ? $departure->copy()->subDays(2) : now();
        $trip->forceFill(['status' => $status, 'created_at' => $created])->save();

        return $trip;
    }

    /**
     * The next rider who does not already travel that day.
     *
     * @param  list<User>  $riders
     */
    private function freeRider(array $riders, Trip $trip): ?User
    {
        $date = $trip->departure_at->toDateString();
        foreach ($riders as $ignored) {
            $rider = $riders[$this->cursor++ % count($riders)];
            if (! isset($this->busy[$rider->id.'|'.$date])) {
                $this->busy[$rider->id.'|'.$date] = true;

                return $rider;
            }
        }

        return null;
    }

    /** One-seat booking in the state the app would leave it in. */
    private function book(Trip $trip, User $rider, string $status): SeatRequest
    {
        $at = $trip->departure_at->isPast() ? $trip->departure_at->copy()->subDay() : now()->subHours(3);
        $accepted = $status === SeatRequest::STATUS_ACCEPTED;

        $request = new SeatRequest(['user_id' => $rider->id, 'trip_id' => $trip->id, 'seats_count' => 1]);
        $request->forceFill([
            'status' => $status,
            'active_slot' => $rider->id.'-'.$trip->id,
            'was_accepted_at' => $accepted ? $at->copy()->addMinutes(20) : null,
            'created_at' => $at,
        ])->save();

        if ($accepted) {
            $trip->decrement('available_seats');
        }

        return $request;
    }

    /** @param  list<string>  $lines */
    private function chat(SeatRequest $request, array $lines): void
    {
        $at = $request->was_accepted_at->copy();
        foreach ($lines as $n => $body) {
            $message = new Message([
                'seat_request_id' => $request->id,
                'sender_id' => $n % 2 === 0 ? $request->user_id : $request->trip->driver_id,
                'body' => $body,
            ]);
            $message->forceFill(['created_at' => $at->addMinutes(4)->copy()])->save();
        }
        $request->forceFill(['rider_last_read_at' => $at, 'driver_last_read_at' => $at])->save();
    }

    private function rate(SeatRequest $request, int $stars, ?string $comment): void
    {
        $rating = new DriverRating([
            'rater_user_id' => $request->user_id,
            'driver_user_id' => $request->trip->driver_id,
            'seat_request_id' => $request->id,
            'rating' => $stars,
            'comment' => $comment,
        ]);
        $rating->forceFill(['created_at' => $request->trip->departure_at->copy()->addHours(20)])->save();
    }
}
