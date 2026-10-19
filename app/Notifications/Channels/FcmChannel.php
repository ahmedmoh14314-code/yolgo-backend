<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Models\DeviceToken;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FcmNotification;
use Throwable;

/**
 * Custom Notification channel that fans a notification out to every
 * FCM device token registered for the recipient.
 *
 * Each priority Notification class declares `'fcm'` in its via()
 * array and exposes a `toFcm($notifiable)` method returning:
 *
 *   [
 *     'title' => string,
 *     'body'  => string,
 *     'data'  => array<string, scalar>   // serializable scalar map
 *   ]
 *
 * The channel:
 *   1. Reads every device_token row for the notifiable.
 *   2. Sends a single Firebase sendMulticast call (one HTTP round-trip
 *      regardless of how many devices the user has).
 *   3. Prunes invalid tokens from the database based on the per-token
 *      response codes Firebase returns. This is the only "garbage
 *      collection" we need — no scheduled cleanup job.
 *
 * All FCM payload `data` values must be strings. Firebase rejects
 * non-string scalars; we cast defensively.
 */
final class FcmChannel
{
    public function __construct(private readonly Messaging $messaging) {}

    public function send(mixed $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toFcm')) {
            return;
        }

        $payload = $notification->toFcm($notifiable);
        if (! is_array($payload)) {
            return;
        }

        $tokens = $this->tokensFor($notifiable);
        if ($tokens === []) {
            return;
        }

        $message = $this->buildMessage($payload);

        try {
            $report = $this->messaging->sendMulticast($message, $tokens);
        } catch (Throwable $e) {
            // Network/SDK failure — surface to logs but never throw.
            // The user's in-app notification (database channel) still
            // landed, so this is a soft degradation.
            Log::warning('FcmChannel multicast failed', [
                'error' => $e->getMessage(),
                'notification' => $notification::class,
            ]);

            return;
        }

        $this->pruneInvalidTokens($report->invalidTokens());
        $this->pruneInvalidTokens($report->unknownTokens());
    }

    /**
     * @return list<string>
     */
    private function tokensFor(mixed $notifiable): array
    {
        if (! method_exists($notifiable, 'deviceTokens')) {
            return [];
        }

        return $notifiable->deviceTokens()
            ->pluck('token')
            ->all();
    }

    /**
     * @param  array{title?: string, body?: string, data?: array<string, mixed>}  $payload
     */
    private function buildMessage(array $payload): CloudMessage
    {
        $message = CloudMessage::new();

        $title = (string) ($payload['title'] ?? '');
        $body = (string) ($payload['body'] ?? '');
        if ($title !== '' || $body !== '') {
            $message = $message->withNotification(
                FcmNotification::create($title, $body),
            );
        }

        // Firebase requires every `data` value to be a string.
        $data = [];
        foreach (($payload['data'] ?? []) as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (is_bool($value)) {
                $data[(string) $key] = $value ? 'true' : 'false';

                continue;
            }
            $data[(string) $key] = (string) $value;
        }
        if ($data !== []) {
            $message = $message->withData($data);
        }

        return $message;
    }

    /**
     * @param  list<string>  $tokens
     */
    private function pruneInvalidTokens(array $tokens): void
    {
        if ($tokens === []) {
            return;
        }
        DeviceToken::query()->whereIn('token', $tokens)->delete();
    }

    /**
     * Catch any per-message errors that surface as exceptions rather
     * than being collected into the multicast report. Wraps
     * NotFound which is the only one we care about — others propagate.
     */
    private function isInvalidTokenError(Throwable $e): bool
    {
        return $e instanceof NotFound;
    }
}
