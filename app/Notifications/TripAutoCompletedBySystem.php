<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Trip;
use App\Support\Geo\TurkeyProvinces;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Sent by the `trips:expire-stale` scheduler when it auto-completes a
 * zombie `in_progress` trip (the driver started it but never tapped
 * "Complete", and the zombie threshold passed). Goes to the trip's driver
 * AND every rider with an accepted seat request. No phone in payload.
 *
 * Payload mirrors the SeatRequest* convention: `toArray()` for the in-app
 * (database) notification, `toFcm()` for the push — both carry `trip_id`
 * so the mobile app can deep-link to the trip.
 */
final class TripAutoCompletedBySystem extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Trip $trip,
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
            'type' => 'trip_auto_completed_by_system',
            'trip_id' => $this->trip->id,
        ];
    }

    /**
     * Neutral wording that reads correctly for both the driver and the
     * accepted riders.
     *
     * @return array{title: string, body: string, data: array<string, mixed>}
     */
    public function toFcm(object $notifiable): array
    {
        $from = TurkeyProvinces::name($this->trip->origin_city);
        $to = TurkeyProvinces::name($this->trip->destination_city);

        return [
            'title' => __('notifications.trip_auto_completed.title'),
            'body' => ($from !== '' && $to !== '')
                ? __('notifications.trip_auto_completed.body_with_route', ['from' => $from, 'to' => $to])
                : __('notifications.trip_auto_completed.body'),
            'data' => $this->toArray($notifiable),
        ];
    }
}
