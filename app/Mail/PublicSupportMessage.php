<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class PublicSupportMessage extends Mailable
{
    public function __construct(
        public readonly string $senderName,
        public readonly string $senderEmail,
        public readonly string $category,
        public readonly string $supportSubject,
        public readonly string $supportMessage,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
            replyTo: [new Address($this->senderEmail, $this->senderName)],
            subject: __('mail.public_support.subject', ['category' => $this->category, 'subject' => $this->supportSubject]),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.public-support',
            text: 'emails.text.public-support',
        );
    }
}
