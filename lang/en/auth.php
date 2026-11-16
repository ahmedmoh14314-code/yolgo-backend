<?php

/*
|--------------------------------------------------------------------------
| Authentication, registration, OTP, password and email verification
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'validation' => [
        'email_required' => 'The email address is required.',
        'email_invalid' => 'The email address is invalid.',
        'password_required' => 'The password is required.',
        'account_type_required' => 'The account type is required.',
        'account_type_in' => 'The account type must be rider or driver.',
        'first_name_required' => 'The first name is required.',
        'last_name_required' => 'The last name is required.',
        'email_taken' => 'This email address is already in use.',
        'phone_required' => 'The phone number is required.',
        'phone_international' => 'Enter a valid Turkish mobile number, for example +90 532 123 45 67.',
        'phone_taken' => 'This phone number is already in use.',
        'password_min' => 'The password must be at least 8 characters.',
        'password_confirmed' => 'The password confirmation does not match.',
        'google_token_required' => 'The Google token is required.',
        'google_token_invalid' => 'The Google token is invalid.',
        'email_enter_valid' => 'Enter a valid email address.',
        'email_used_by_another' => 'This email address is used by another account.',
        'email_too_long' => 'The email address is too long.',
        'otp_required' => 'The verification code is required.',
        'otp_format' => 'The verification code must be 6 digits.',
        'device_token_required' => 'The device token is required.',
        'platform_required' => 'The device platform is required.',
        'platform_in' => 'The device platform must be ios or android.',
        'first_name_too_long' => 'The first name is too long.',
        'last_name_too_long' => 'The last name is too long.',
        'phone_invalid' => 'Enter a valid Turkish mobile number, for example +90 532 123 45 67.',
        'reset_code_required' => 'The reset code is required.',
        'reset_code_format' => 'The code must be 6 digits.',
        'new_password_required' => 'The new password is required.',
        'current_password_required' => 'The current password is required.',
        'password_different' => 'The new password must be different from the current one.',
    ],
    'password_reset' => [
        'invalid_code' => 'The code is incorrect or has expired. Check the code or request a new one.',
        'code_sent' => 'If this email address is registered with us, you will receive an email with a reset code.',
        'too_many_attempts' => 'Too many attempts. Please request a new code.',
        'account_not_found' => 'Account not found.',
        'reset_success' => 'Your password has been updated. You can sign in now.',
    ],
    'password_change' => [
        'no_current_password' => 'You cannot change the current password for this account. Use password reset by email to set a new password.',
        'current_password_incorrect' => 'The current password is incorrect.',
        'success' => 'Your password has been updated.',
    ],
    'otp' => [
        'invalid' => 'The verification code is incorrect.',
        'expired' => 'The verification code has expired. Request a new one.',
        'too_many_attempts' => 'Too many attempts. Request a new code.',
        'not_found' => 'There is no active verification code. Request a new one.',
    ],
    'email_verification' => [
        'success_title' => 'Email verified',
        'success_headline' => 'Verification successful',
        'success_body' => 'Your email address has been confirmed. You can now return to the app and continue.',
        'already_title' => 'Email already verified',
        'already_headline' => 'Already verified',
        'already_body' => 'Your email address is already verified. You can return to the app.',
        'invalid_title' => 'Invalid link',
        'invalid_headline' => 'Verification failed',
        'invalid_body' => 'This link is invalid or has expired. Open the app and request a new verification link.',
    ],
    'change_email' => [
        'already_verified' => 'Your email address is already verified and cannot be changed here.',
        'same_email' => 'This is your current email address. Enter a different one.',
        'taken' => 'This email address is used by another account.',
    ],
    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',
];
