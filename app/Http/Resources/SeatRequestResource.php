<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Message;
use App\Models\Trip;
use App\Models\User;
use App\Support\Geo\TurkeyProvinces;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Base shape always present:
 *   id, user_id, trip_id, status, created_at
 *
 * Conditional nested objects (only rendered when the caller eager-loads
 * the corresponding relation — callers control this):
 *
 *   user  — { id, first_name, last_name }
 *           Loaded by TripController::tripSeatRequests so the driver
 *           viewing requests on their own trip sees the rider's name.
 *           Authorization for this path is enforced in the controller
 *           (driver-only check); the resource just reflects what was
 *           loaded.
 *
 *   trip  — { id, origin_city, origin_area, destination_city,
 *             destination_area, departure_at, available_seats, price,
 *             currency, driver: { id, first_name, last_name } }
 *           Loaded by SeatRequestController::myIndex so the
 *           authenticated rider sees each request with enough trip
 *           context to render a list row without a second fetch.
 *
 * Intentionally NOT exposed here even if the relations are loaded:
 *   - user.phone, user.email, user.profile_photo_path
 *   - trip.driver.phone, trip.driver.email, trip.driver.profile_photo_path
 *   - trip.notes, trip.status, trip.created_at
 *   - any verification flags
 * Only the minimum fields the mobile list rows need.
 *
 * @property int $id
 * @property int $user_id
 * @property int $trip_id
 * @property string $status
 * @property Carbon $created_at
 * @property-read User|null $user
 * @property-read Trip|null $trip
 */
final class SeatRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $caller = $request->user();
        $isParticipant = $caller !== null && (
            $this->user_id === $caller->id
            || ($this->relationLoaded('trip') && $this->trip?->driver_id === $caller->id)
        );
        // Chat fields key off `was_accepted_at` (persistent) instead of
        // current `status` — past-trip chats remain accessible to the
        // mobile so users can review history forever.
        $showChatFields = $isParticipant && $this->was_accepted_at !== null;

        // `chat_writable` is the single boolean the mobile uses to enable
        // or disable the message input. Per product policy the chat is
        // writable for life once the booking was ever accepted — trip
        // terminal status (completed/cancelled/expired) does NOT make it
        // read-only. So write access == read access here, mirroring
        // ContactService::authorizeParticipantCanSend. Computed
        // server-side so the rule lives in one place; the mobile never
        // re-derives it.
        $chatWritable = $showChatFields;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'trip_id' => $this->trip_id,
            'seats_count' => $this->seats_count ?? 1,
            'status' => $this->status,
            'was_accepted_at' => $this->was_accepted_at?->toIso8601String(),
            'chat_writable' => $chatWritable,
            'created_at' => $this->created_at->toIso8601String(),
            'unread_count' => $showChatFields ? $this->unreadCount($caller) : 0,
            'last_message' => $showChatFields ? $this->loadLastMessage() : null,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'first_name' => $this->user->first_name,
                'last_name' => $this->user->last_name,
                'profile_photo_url' => $this->user->profilePhotoUrl(),
            ]),
            'trip' => $this->whenLoaded('trip', fn () => [
                'id' => $this->trip->id,
                'origin_city' => $this->trip->origin_city,
                'origin_city_name' => TurkeyProvinces::name($this->trip->origin_city),
                'origin_area' => $this->trip->origin_area,
                'destination_city' => $this->trip->destination_city,
                'destination_city_name' => TurkeyProvinces::name($this->trip->destination_city),
                'destination_area' => $this->trip->destination_area,
                'departure_at' => $this->trip->departure_at->toIso8601String(),
                'available_seats' => $this->trip->available_seats,
                'price' => $this->trip->price,
                'currency' => $this->trip->currency ?? Trip::CURRENCY_TRY,
                'status' => $this->trip->status,
                'driver' => [
                    'id' => $this->trip->driver->id,
                    'first_name' => $this->trip->driver->first_name,
                    'last_name' => $this->trip->driver->last_name,
                    'profile_photo_url' => $this->trip->driver->profilePhotoUrl(),
                ],
            ]),
        ];
    }

    /**
     * Fallback for single-resource mutation responses. List endpoints preload
     * `unread_count` in their page query to avoid one count per booking.
     */
    private function computeUnread(User $caller): int
    {
        $isRider = $this->user_id === $caller->id;
        $lastReadAt = $isRider
            ? $this->rider_last_read_at
            : $this->driver_last_read_at;

        $query = Message::where('seat_request_id', $this->id)
            ->where('sender_id', '!=', $caller->id);

        if ($lastReadAt !== null) {
            $query->where('created_at', '>', $lastReadAt);
        }

        return $query->count();
    }

    private function unreadCount(User $caller): int
    {
        if (array_key_exists('unread_count', $this->resource->getAttributes())) {
            return (int) $this->resource->getAttribute('unread_count');
        }

        return $this->computeUnread($caller);
    }

    /**
     * @return array{body: string, sender_id: int, created_at: string}|null
     */
    private function loadLastMessage(): ?array
    {
        /** @var Message|null $message */
        $message = $this->relationLoaded('latestMessage')
            ? $this->resource->getRelation('latestMessage')
            : Message::where('seat_request_id', $this->id)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();

        if ($message === null) {
            return null;
        }

        return [
            'body' => $message->body,
            'sender_id' => $message->sender_id,
            'created_at' => $message->created_at->toIso8601String(),
        ];
    }
}
