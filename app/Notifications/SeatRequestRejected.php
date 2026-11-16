<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\SeatRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Sent to the rider when the driver rejects their seat request.
 */
final class SeatRequestRejected extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly SeatRequest $seatRequest,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'fcm'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'seat_request_rejected',
            'seat_request_id' => $this->seatRequest->id,
            'trip_id' => $this->seatRequest->trip_id,
        ];
    }

    /**
     * @return array{title: string, body: string, data: array<string, mixed>}
     */
    public function toFcm(object $notifiable): array
    {
        return [
            'title' => __('notifications.seat_request_rejected.title'),
            'body' => __('notifications.seat_request_rejected.body'),
            'data' => $this->toArray($notifiable),
        ];
    }
}
