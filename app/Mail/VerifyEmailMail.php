<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class VerifyEmailMail extends Mailable
{
    public function __construct(
        public readonly string $verificationUrl,
    ) {}

    public function envelope(): Envelope
    {
        // Explicit branded From, both parts config-driven (config/mail.php
        // defaults the display name to "Yolgo"). Deliverability (SPF/DKIM
        // alignment) is the server's concern.
        return new Envelope(
            from: new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
            subject: __('mail.verify_email.subject'),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.verify-email',
            text: 'emails.text.verify-email',
        );
    }
}
