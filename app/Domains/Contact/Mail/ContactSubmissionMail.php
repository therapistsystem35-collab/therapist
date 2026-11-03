<?php

declare(strict_types=1);

namespace App\Domains\Contact\Mail;

use App\Core\Mail\ReactMailable;
use App\Domains\Contact\DTO\ContactSubmissionData;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A website contact message to the TheraLink inbox (resources/js/mail/ContactSubmissionMail.tsx).
 * Always in English: the team reads it.
 */
final class ContactSubmissionMail extends ReactMailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly ContactSubmissionData $submission,
    ) {
        $this->locale('en');
    }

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
            subject: __('mail.contact_submission.subject', [], 'en'),
        );
    }

    /**
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }

    protected function template(): string
    {
        return 'contact-submission';
    }

    /**
     * @return array<string, mixed>
     */
    protected function props(): array
    {
        return [
            'name' => $this->submission->name,
            'email' => $this->submission->email,
            'message' => $this->submission->message,
        ];
    }
}
