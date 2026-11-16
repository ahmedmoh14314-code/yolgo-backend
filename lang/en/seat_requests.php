<?php

/*
|--------------------------------------------------------------------------
| Seat request (booking) validation and lifecycle messages
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'errors' => [
        'invalid_transition' => 'This action cannot be performed on the request in its current status.',
        'trip_departed' => 'The time for this trip has passed.',
        'not_enough_seats_for_count' => 'There are not enough seats available for this number.',
        'not_enough_seats' => 'There are not enough seats available.',
        'cannot_cancel_after_start' => 'A booking cannot be cancelled after the trip has started or ended.',
        'trip_unavailable' => 'Trip is not available for requests.',
        'duplicate_active' => 'You already have an active request for this trip.',
        'only_pending_can_be_accepted' => 'Only pending requests can be accepted.',
        'only_pending_or_accepted_can_be_cancelled' => 'Only pending or accepted requests can be cancelled.',
    ],
    'validation' => [
        'trip_id_required' => 'The trip ID is required.',
        'trip_id_exists' => 'The selected trip does not exist.',
    ],
];
