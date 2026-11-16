<?php

/*
|--------------------------------------------------------------------------
| Push notification copy (FCM title/body)
|--------------------------------------------------------------------------
|
| Rendered in the RECIPIENT's locale (User::preferredLocale()), never the
| locale of the request that triggered the event. The `type` and id fields
| of the data payload are machine-readable and are never translated.
|
*/

return [
    'trip_started' => [
        'title' => 'Your trip has started',
        'body' => 'Your trip has started.',
        'body_with_route' => 'Your trip from :from to :to has started.',
    ],
    'trip_expired' => [
        'title' => 'Trip expired',
        'body' => 'Your trip expired automatically because it did not start on time.',
        'body_with_route' => 'Your trip from :from to :to expired automatically because it did not start on time.',
    ],
    'trip_completed' => [
        'title' => 'Your trip is complete',
        'body' => 'We hope you had a good trip. You can now rate it.',
    ],
    'trip_auto_completed' => [
        'title' => 'Trip completed',
        'body' => 'Your trip was completed automatically after its scheduled time ended.',
        'body_with_route' => 'Your trip from :from to :to was completed automatically after its scheduled time ended.',
    ],
    'trip_cancelled' => [
        'title' => 'Trip cancelled',
        'body' => 'The driver cancelled the trip.',
        'body_with_driver' => ':driver cancelled the trip.',
    ],
    'seat_request_created' => [
        'title' => 'New booking request',
        'body' => 'You have a new booking request.',
        'body_with_rider' => ':rider has asked to join your trip.',
    ],
    'seat_request_accepted' => [
        'title' => 'Your request was accepted',
        'body' => 'Your booking request was accepted.',
        'body_with_driver' => ':driver accepted your booking request.',
    ],
    'seat_request_rejected' => [
        'title' => 'Your request was declined',
        'body' => 'Your booking request for this trip was not accepted.',
    ],
    'booking_withdrawn' => [
        'title' => 'Booking request withdrawn',
        'body' => 'The rider withdrew their booking request before you accepted it.',
    ],
    'booking_cancelled' => [
        'title' => 'Booking cancelled',
        'body_by_rider' => 'The rider cancelled their booking before the trip started.',
        'body_by_driver' => 'The driver cancelled your booking before the trip started.',
    ],
    'new_message' => [
        'title' => 'New message',
        'body' => 'You have a new message.',
    ],
];
