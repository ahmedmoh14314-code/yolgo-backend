<?php

declare(strict_types=1);

namespace App\Services\Contact;

use App\Models\SeatRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Owns the contact-unlock access control.
 *
 * Trust rule (docs/trust-sensitive-areas.md § 5):
 * Phone numbers are visible ONLY after acceptance, ONLY to the two
 * participants (driver + rider). Every other combination returns 403.
 */
final class ContactService
{
    /**
     * Returns the counterpart's contact info if authorized.
     *
     * @return array{phone: string, first_name: string, last_name: string}
     */
    public function getCounterpartContact(User $caller, int $seatRequestId): array
    {
        $sr = SeatRequest::with('trip')->findOrFail($seatRequestId);

        $this->authorizeParticipant($caller, $sr);

        if ($sr->status !== SeatRequest::STATUS_ACCEPTED) {
            throw new AuthorizationException('Contact is only available after acceptance.');
        }

        $counterpart = $this->resolveCounterpart($caller, $sr);

        // Defensive self-dealing guard: never reveal a user's own contact
        // info to themselves. authorizeParticipant assumes rider and driver
        // are distinct (guaranteed by the own-trip booking guard +
        // unique(user_id, trip_id)); this asserts it so corrupt data can't
        // leak a self-reveal.
        if ($counterpart->id === $caller->id) {
            throw new AuthorizationException('Cannot reveal your own contact information.');
        }

        return [
            'phone' => $counterpart->phone,
            'first_name' => $counterpart->first_name,
            'last_name' => $counterpart->last_name,
        ];
    }

    /**
     * Contact-unlock gate (phone reveal): requires *currently* accepted.
     * If a booking was accepted then cancelled, contact info should not
     * be revealed — phone visibility is more sensitive than chat read
     * access. Used by getCounterpartContact only.
     */
    public function authorizeParticipantOnAccepted(User $caller, SeatRequest $sr): void
    {
        $this->authorizeParticipant($caller, $sr);

        if ($sr->status !== SeatRequest::STATUS_ACCEPTED) {
            throw new AuthorizationException('This action requires an accepted booking.');
        }
    }

    /**
     * Chat READ gate — lifelong, decoupled from current `status` and
     * decoupled from trip lifecycle. A user can read past chat history
     * forever as long as the booking was ever accepted (`was_accepted_at`
     * is never cleared once set; see SeatRequestService::accept).
     *
     * Used by MessageController::index and ChatService::markRead.
     */
    public function authorizeParticipantOnEverAccepted(User $caller, SeatRequest $sr): void
    {
        $this->authorizeParticipant($caller, $sr);

        if ($sr->was_accepted_at === null) {
            throw new AuthorizationException('Chat actions require an accepted booking.');
        }
    }

    /**
     * Chat WRITE gate — per product policy, identical to the READ gate:
     * a participant may send messages for life once the booking was ever
     * accepted (`was_accepted_at` is set). Trip terminal status
     * (completed/cancelled/expired) does NOT close the chat, and a booking
     * cancelled after a prior acceptance stays writable. The only thing
     * that blocks writing is "never accepted" (was_accepted_at === null).
     *
     * NOTE: contact reveal (phone) remains stricter — see
     * getCounterpartContact, which still requires a *currently* accepted
     * booking. Do not conflate the two.
     *
     * Used by MessageController::store.
     */
    public function authorizeParticipantCanSend(User $caller, SeatRequest $sr): void
    {
        $this->authorizeParticipantOnEverAccepted($caller, $sr);
    }

    private function authorizeParticipant(User $caller, SeatRequest $sr): void
    {
        $isRider = $sr->user_id === $caller->id;
        $isDriver = $sr->trip->driver_id === $caller->id;

        if (! $isRider && ! $isDriver) {
            throw new AuthorizationException('You are not a participant in this booking.');
        }
    }

    private function resolveCounterpart(User $caller, SeatRequest $sr): User
    {
        if ($sr->user_id === $caller->id) {
            // Caller is the rider → return the driver.
            return $sr->trip->driver;
        }

        // Caller is the driver → return the rider.
        return $sr->user;
    }
}
