<?php

/*
|--------------------------------------------------------------------------
| API error envelope messages (bootstrap/app.php, middleware)
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'validation_error' => 'The given data was invalid.',
    'unauthenticated' => 'You need to sign in to do this.',
    'invalid_google_token' => 'We could not verify your Google account. Please try again.',
    'forbidden' => 'You do not have permission to do this.',
    'not_found' => 'The requested route or resource was not found.',
    'rate_limited' => 'Too many attempts. Please try again later.',
    'idempotency_conflict' => 'This idempotency key has already been used with a different request.',
    'account_disabled' => 'This admin account is disabled.',
    'account_suspended' => 'This account has been suspended. Please contact support for more information.',
    'state_conflict' => 'This action cannot be completed in the current state.',
    'cannot_book_with_active_trip' => 'You cannot book another trip while you have an active trip as a driver. Complete or cancel your trip first.',
    'driver_not_eligible' => 'Please complete your profile before publishing a trip.',
    'internal_error' => 'An unexpected error occurred.',
    'idempotency_key_required' => 'The Idempotency-Key header is required for this request.',
];
