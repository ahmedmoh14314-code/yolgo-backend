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
        // Explicit branded From: the display name is رحّال by code, so a
        // stale MAIL_FROM_NAME on the server can never label this mail as
        // "Laravel". The address stays config-driven — deliverability
        // (SPF/DKIM alignment) is the server's concern.
        return new Envelope(
            from: new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
            subject: 'تأكيد البريد الإلكتروني - رحّال',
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
