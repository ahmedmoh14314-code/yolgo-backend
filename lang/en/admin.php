<?php

/*
|--------------------------------------------------------------------------
| Admin API messages
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'errors' => [
        'cannot_change_own_role' => 'You cannot change the role of your own account.',
        'cannot_disable_self' => 'You cannot disable your own account.',
        'permanent_suspension_super_admin_only' => 'Only a super admin can suspend an account permanently.',
        'user_not_suspended' => 'This user is not currently suspended.',
        'case_not_about_user' => 'This case is not about a user.',
        'case_not_about_trip' => 'This case is not about a trip.',
        'case_review_requires_open' => 'A review can only be started on an open case.',
        'case_already_closed' => 'This case is already closed.',
    ],
    'two_factor' => [
        'no_pending_setup' => 'There is no pending setup to confirm.',
        'invalid_code' => 'The code is incorrect.',
    ],
    'validation' => [
        'subject_not_found' => 'The selected subject does not exist.',
    ],
];
