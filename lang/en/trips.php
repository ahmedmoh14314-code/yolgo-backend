<?php

/*
|--------------------------------------------------------------------------
| Trip validation and trip lifecycle messages
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'errors' => [
        'invalid_transition' => 'This action cannot be performed on the trip in its current status.',
        'already_cancelled' => 'Trip is already cancelled.',
        'already_completed' => 'Trip is already completed.',
        'ended_cannot_edit' => 'This trip has ended and can no longer be edited.',
        // The mobile EditTripScreen currently matches "4" in this message and
        // "seat" in the two seat messages below to pick a UI response. Keep
        // them until the app switches to stable error codes.
        'edit_window_closed' => 'A trip cannot be edited less than 4 hours before departure.',
        'seats_exceed_capacity' => 'The number of seats cannot exceed the vehicle capacity.',
        'seats_below_accepted' => 'The number of seats cannot be lower than the number of accepted passengers.',
        'expired_cannot_cancel' => 'This trip has expired and cannot be cancelled.',
        'active_cannot_cancel' => 'A trip that is currently in progress cannot be cancelled.',
        'cannot_start' => 'This trip cannot be started.',
        'not_in_progress' => 'This trip is not currently in progress.',
    ],
    'validation' => [
        'origin_city_required' => 'The departure city is required.',
        'origin_area_required' => 'The departure area is required.',
        'destination_city_required' => 'The destination city is required.',
        'destination_area_required' => 'The destination area is required.',
        'city_unknown' => 'Choose a province from the list.',
        'same_city' => 'The destination must be different from the departure city.',
        'departure_at_required' => 'The departure time is required.',
        'departure_at_future' => 'The departure time must be in the future.',
        'available_seats_required' => 'The number of available seats is required.',
        'available_seats_min' => 'The number of seats must be at least 1.',
        'available_seats_capacity' => 'The number of seats cannot exceed the vehicle capacity.',
        'price_required' => 'The price is required.',
        'price_min' => 'The price must be at least 1.',
        'price_max' => 'The price exceeds the maximum allowed.',
        'currency_unsupported' => 'This currency is not supported.',
        'notes_max' => 'Notes cannot be longer than 500 characters.',
        'price_integer' => 'The price must be a whole number.',
        'price_positive' => 'The price must be greater than zero.',
        'available_seats_integer' => 'The number of seats must be a whole number.',
        'available_seats_max' => 'The number of seats cannot be more than 10.',
        'departure_at_date' => 'The date format is invalid.',
    ],
];
