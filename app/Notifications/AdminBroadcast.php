<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Generic admin-sent notification. Future admin panel will dispatch
 * these to specific users (support replies) or broadcast to many
 * users (announcements, maintenance, promotions).
 *
 * Example usage from a future admin controller:
 *
 *   $user->notify(new AdminBroadcast(
 *       title: 'Terms updated',
 *       body:  'Our Terms of Use have been updated. Please review them.',
 *       cta:   ['screen' => 'Terms'],
 *   ));
 */
final class AdminBroadcast extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>|null  $cta  optional deep-link payload
     */
    public function __construct(
        private readonly string $title,
        private readonly string $body,
        private readonly ?array $cta = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'admin_broadcast',
            'title' => $this->title,
            'body' => $this->body,
            'cta' => $this->cta,
        ];
    }
}
