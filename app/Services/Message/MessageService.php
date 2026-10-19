<?php

declare(strict_types=1);

namespace App\Services\Message;

use App\Models\Message;
use App\Models\SeatRequest;
use App\Models\User;
use App\Services\Contact\ContactService;
use App\Services\Notification\NotificationDispatchService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class MessageService
{
    public function __construct(
        private readonly ContactService $contactService,
        private readonly NotificationDispatchService $notifications,
    ) {}

    /**
     * Send a chat message on a booking thread.
     *
     * WRITE gate (lifelong chat policy): authorization is participant +
     * was_accepted_at — NOT current trip status. Once a booking was ever
     * accepted the chat stays writable for life; terminal trip statuses
     * (completed/cancelled/expired) do NOT block sending. The only
     * rejection is a never-accepted booking or a non-participant (403). See
     * ContactService::authorizeParticipantCanSend.
     */
    public function send(User $sender, int $seatRequestId, string $body): Message
    {
        $seatRequest = SeatRequest::with('trip')->findOrFail($seatRequestId);

        $this->contactService->authorizeParticipantCanSend($sender, $seatRequest);

        $message = Message::create([
            'seat_request_id' => $seatRequest->id,
            'sender_id' => $sender->id,
            'body' => $body,
        ]);

        // Notify the counterpart (targeting owned by the dispatch service —
        // the other party of the booking, never the sender).
        $this->notifications->newMessage($message);

        // fresh() re-reads so created_at (DB default) is populated.
        return $message->fresh();
    }

    /**
     * Paginated thread history, newest first.
     *
     * READ gate: lifelong access — past chats remain readable forever once
     * the booking was ever accepted.
     *
     * @return LengthAwarePaginator<Message>
     */
    public function list(User $reader, int $seatRequestId): LengthAwarePaginator
    {
        $seatRequest = SeatRequest::with('trip')->findOrFail($seatRequestId);

        $this->contactService->authorizeParticipantOnEverAccepted($reader, $seatRequest);

        return Message::where('seat_request_id', $seatRequest->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);
    }
}
