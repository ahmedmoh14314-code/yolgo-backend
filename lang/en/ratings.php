<?php

/*
|--------------------------------------------------------------------------
| Driver rating messages
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'errors' => [
        'self_rating' => 'You cannot rate yourself.',
        'not_your_booking' => 'This booking does not belong to you.',
        'wrong_driver' => 'This booking is not with this driver.',
        'not_accepted' => 'You can only rate after the booking has been accepted.',
        'trip_not_completed' => 'You can only rate after the trip has been completed.',
    ],
    'validation' => [
        'seat_request_required' => 'The booking is required.',
        'seat_request_exists' => 'The booking does not exist.',
        'rating_required' => 'The rating is required.',
        'rating_in' => 'The rating must be between 1 and 5.',
        'comment_max' => 'The comment cannot be longer than 1000 characters.',
    ],
];
