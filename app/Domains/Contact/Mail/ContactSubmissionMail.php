<?php

declare(strict_types=1);

namespace App\Domains\Contact\Mail;

use App\Domains\Contact\DTO\ContactSubmissionData;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class ContactSubmissionMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly ContactSubmissionData $submission,
    ) {}

    public function envelope(): Envelope
    {
        /** @var array{address?: mixed, name?: mixed} $from */
        $from = (array) config('mail.from', []);
        $fromName = trim((string) ($from['name'] ?? ''));

        return new Envelope(
            from: new Address(
                trim((string) ($from['address'] ?? '')),
                $fromName !== '' ? $fromName : null,
            ),
            replyTo: [
                new Address($this->submission->email, $this->submission->name),
            ],
            subject: 'New TheraLink website contact submission',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.contact-submission',
        );
    }

    /**
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
