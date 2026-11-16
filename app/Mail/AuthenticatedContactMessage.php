<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class AuthenticatedContactMessage extends Mailable
{
    public function __construct(
        public readonly string $senderName,
        public readonly string $senderEmail,
        public readonly string $senderPhone,
        public readonly string $contactSubject,
        public readonly string $contactMessage,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
            subject: __('mail.contact.subject', ['subject' => $this->contactSubject]),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.authenticated-contact',
            text: 'emails.text.authenticated-contact',
        );
    }
}
