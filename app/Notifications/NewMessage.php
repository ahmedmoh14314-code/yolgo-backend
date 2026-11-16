<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Sent to the counterpart (other party of an accepted seat-request)
 * when a new chat message arrives.
 */
final class NewMessage extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Message $message,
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
            'type' => 'new_message',
            'seat_request_id' => $this->message->seat_request_id,
            'sender_name' => $this->message->sender?->first_name,
            // Keep a short preview so the notifications list can show
            // a snippet without a second fetch. 120 chars is enough
            // for the row layout; longer content stays in Chat.
            'preview' => mb_substr($this->message->body, 0, 120),
        ];
    }

    /**
     * Push payload for chat messages. Title is the sender's name so
     * the user sees WHO it's from at a glance; body is the preview.
     *
     * @return array{title: string, body: string, data: array<string, mixed>}
     */
    public function toFcm(object $notifiable): array
    {
        $senderName = (string) ($this->message->sender?->first_name ?? '');
        $preview = (string) mb_substr($this->message->body, 0, 120);

        return [
            'title' => $senderName !== '' ? $senderName : __('notifications.new_message.title'),
            'body' => $preview !== '' ? $preview : __('notifications.new_message.body'),
            'data' => $this->toArray($notifiable),
        ];
    }
}
