<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\SeatRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Sent to the counterpart when a rider or driver cancels a specific
 * booking. Covers both an ACCEPTED booking being cancelled and a
 * still-PENDING request being withdrawn by the rider — the copy
 * differs, the payload type stays `booking_cancelled` so the mobile
 * client's existing routing/inbox handling applies to both.
 * No phone in payload.
 */
final class BookingCancelled extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly SeatRequest $seatRequest,
        private readonly string $cancelledBy,
        private readonly bool $wasAccepted = true,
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
            'type' => 'booking_cancelled',
            'seat_request_id' => $this->seatRequest->id,
            'trip_id' => $this->seatRequest->trip_id,
            'cancelled_by' => $this->cancelledBy,
            'was_accepted' => $this->wasAccepted,
        ];
    }

    /**
     * @return array{title: string, body: string, data: array<string, mixed>}
     */
    public function toFcm(object $notifiable): array
    {
        if (! $this->wasAccepted) {
            // Pending withdrawal — only the rider can withdraw their own
            // request, so the recipient is always the driver.
            return [
                'title' => __('notifications.booking_withdrawn.title'),
                'body' => __('notifications.booking_withdrawn.body'),
                'data' => $this->toArray($notifiable),
            ];
        }

        return [
            'title' => __('notifications.booking_cancelled.title'),
            'body' => $this->cancelledBy === 'rider'
                ? __('notifications.booking_cancelled.body_by_rider')
                : __('notifications.booking_cancelled.body_by_driver'),
            'data' => $this->toArray($notifiable),
        ];
    }
}
