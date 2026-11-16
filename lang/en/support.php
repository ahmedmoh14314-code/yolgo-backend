<?php

/*
|--------------------------------------------------------------------------
| Contact and public support forms
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'validation' => [
        'subject_required' => 'The subject is required.',
        'subject_too_long' => 'The subject is too long.',
        'message_required' => 'The message is required.',
        'message_too_long' => 'The message is too long.',
        'name_required' => 'The name is required.',
        'name_too_long' => 'The name is too long.',
        'email_required' => 'The email address is required.',
        'email_invalid' => 'Enter a valid email address.',
        'category_required' => 'Choose a request type.',
        'category_invalid' => 'The request type is invalid.',
        'subject_invalid_characters' => 'The subject contains invalid characters.',
        'details_required' => 'Please describe your request.',
        'message_too_short' => 'Please add enough detail for us to help you.',
        'submission_failed' => 'Your request could not be sent.',
    ],
    'contact_sent' => 'Your message has been sent. We will get back to you soon.',
    'categories' => [
        'safety' => 'Safety or abuse report',
        'account_deletion' => 'Account and data deletion',
        'privacy' => 'Privacy and data',
        'other' => 'Other request',
        'support' => 'Technical support',
    ],
    'public_sent' => 'We have received your message. The Yolgo team will review it and reply by email.',
];
