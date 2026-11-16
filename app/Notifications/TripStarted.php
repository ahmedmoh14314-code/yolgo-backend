<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Trip;
use App\Support\Geo\TurkeyProvinces;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Sent to each accepted rider when the driver STARTS the trip
 * (published|full -> in_progress). Distinct from the system-driven
 * TripAutoCompletedBySystem; this is the driver-initiated departure.
 *
 * Payload mirrors the other trip notifications: `toArray()` for the
 * in-app (database) row, `toFcm()` for the push — both carry `trip_id`
 * plus the recipient's `seat_request_id` so the mobile app can deep-link
 * straight to the rider's ActiveTrip screen. No phone in payload.
 */
final class TripStarted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Trip $trip,
        private readonly int $seatRequestId,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'fcm'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'trip_started',
            'trip_id' => $this->trip->id,
            'seat_request_id' => $this->seatRequestId,
            'driver_name' => $this->trip->driver?->first_name,
        ];
    }

    /**
     * @return array{title: string, body: string, data: array<string, mixed>}
     */
    public function toFcm(object $notifiable): array
    {
        $from = TurkeyProvinces::name($this->trip->origin_city);
        $to = TurkeyProvinces::name($this->trip->destination_city);

        return [
            'title' => __('notifications.trip_started.title'),
            'body' => ($from !== '' && $to !== '')
                ? __('notifications.trip_started.body_with_route', ['from' => $from, 'to' => $to])
                : __('notifications.trip_started.body'),
            'data' => $this->toArray($notifiable),
        ];
    }
}
