<?php

/*
|--------------------------------------------------------------------------
| Transactional email copy
|--------------------------------------------------------------------------
|
| User-facing emails render in the recipient's locale (verification) or the
| requester's locale (password reset). Messages addressed to the Yolgo team
| (support / contact) always render in the default locale.
|
*/

return [
    'brand' => 'Yolgo',
    'logo_alt' => 'Yolgo logo',
    'footer' => [
        'help' => 'Need help?',
        'privacy' => 'Privacy Policy',
        'terms' => 'Terms of Use',
        'support' => 'Support',
        'copyright' => '© :year Yolgo. All rights reserved.',
    ],
    'verify_email' => [
        'subject' => 'Confirm your email address - Yolgo',
        'preheader' => 'Confirm your email address to continue using Yolgo.',
        'heading' => 'Confirm your email address',
        'greeting' => 'Hello,',
        'intro' => 'Click the button below to confirm your email address and continue using Yolgo.',
        'text_intro' => 'Use the link below to confirm your email address and continue using Yolgo:',
        'action' => 'Confirm email address',
        'ignore' => 'If you did not create a Yolgo account, you can ignore this email.',
        'fallback' => 'If the button does not work, copy and paste this link into your browser:',
    ],
    'password_reset' => [
        'subject' => 'Your password reset code - Yolgo',
        'preheader' => 'The password reset code for your Yolgo account.',
        'heading' => 'Password reset code',
        'intro' => 'Use the code below to reset your password. The code is valid for 15 minutes.',
        'ignore' => 'If you did not request a password reset, you can ignore this email.',
    ],
    'labels' => [
        'name' => 'Name',
        'email' => 'Email',
        'phone' => 'Phone',
        'category' => 'Category',
        'subject' => 'Subject',
    ],
    'public_support' => [
        'subject' => 'Yolgo website | :category: :subject',
        'title' => 'New support message',
        'preheader' => 'A new message from the Yolgo website support form.',
        'heading' => 'Message from the Yolgo website',
    ],
    'contact' => [
        'subject' => 'Contact us: :subject',
        'title' => 'New contact message',
        'preheader' => 'A new message from a registered Yolgo app user.',
        'heading' => 'Message from the Yolgo app',
    ],
];
