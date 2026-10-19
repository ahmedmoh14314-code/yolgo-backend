<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\SeatRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Sent to the trip's driver when a rider creates a seat request.
 */
final class SeatRequestCreated extends Notification implements ShouldQueue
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
            'type' => 'seat_request_created',
            'seat_request_id' => $this->seatRequest->id,
            'trip_id' => $this->seatRequest->trip_id,
            'rider_name' => $this->seatRequest->user->first_name,
        ];
    }

    /**
     * FCM payload for the driver's push. Mirrors toArray()'s data so
     * the mobile client can use identical deep-link logic whether the
     * user opened the in-app notifications list or tapped a push.
     *
     * @return array{title: string, body: string, data: array<string, mixed>}
     */
    public function toFcm(object $notifiable): array
    {
        $riderName = (string) $this->seatRequest->user?->first_name;

        return [
            'title' => 'طلب حجز جديد',
            'body' => $riderName !== ''
                ? "طلب {$riderName} الانضمام إلى رحلتك."
                : 'وصلك طلب حجز جديد.',
            'data' => $this->toArray($notifiable),
        ];
    }
}
