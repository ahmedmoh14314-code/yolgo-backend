<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Trip;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Sent to each accepted rider when the driver MANUALLY completes the trip
 * (in_progress -> completed). Kept DISTINCT from TripAutoCompletedBySystem
 * (the scheduler's zombie auto-complete) — different class and `type` so
 * the two completion paths stay distinguishable on the client.
 *
 * Payload carries `trip_id` plus the recipient's `seat_request_id` so the
 * mobile app can deep-link to the rider's ActiveTrip screen, where the
 * rating prompt is shown. No phone in payload.
 */
final class TripCompleted extends Notification implements ShouldQueue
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
            'type' => 'trip_completed',
            'trip_id' => $this->trip->id,
            'seat_request_id' => $this->seatRequestId,
        ];
    }

    /**
     * @return array{title: string, body: string, data: array<string, mixed>}
     */
    public function toFcm(object $notifiable): array
    {
        return [
            'title' => __('notifications.trip_completed.title'),
            'body' => __('notifications.trip_completed.body'),
            'data' => $this->toArray($notifiable),
        ];
    }
}
