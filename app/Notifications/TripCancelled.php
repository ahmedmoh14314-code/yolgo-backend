<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Trip;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Sent to each accepted rider when the driver cancels the entire trip.
 * No phone in payload.
 */
final class TripCancelled extends Notification implements ShouldQueue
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
            'type' => 'trip_cancelled',
            'trip_id' => $this->trip->id,
            'driver_name' => $this->trip->driver->first_name,
        ];
    }

    /**
     * @return array{title: string, body: string, data: array<string, mixed>}
     */
    public function toFcm(object $notifiable): array
    {
        $driverName = (string) $this->trip->driver?->first_name;

        return [
            'title' => __('notifications.trip_cancelled.title'),
            'body' => $driverName !== ''
                ? __('notifications.trip_cancelled.body_with_driver', ['driver' => $driverName])
                : __('notifications.trip_cancelled.body'),
            'data' => $this->toArray($notifiable),
        ];
    }
}
