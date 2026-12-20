<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Mail;

use App\Core\Mail\ReactMailable;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A public contact form enquiry to the TheraLink inbox (resources/js/mail/ContactReceivedMail.tsx).
 * Always in English: the team reads it.
 */
class ContactFormReceived extends ReactMailable
{
    public function __construct(
        public readonly ContactSubmissionData $submission,
    ) {
        $this->locale('en');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address'),
                (string) config('mail.from.name'),
            ),
            replyTo: [new Address($this->submission->email, $this->submission->name)],
            subject: __('mail.contact_received.subject', [
                'type' => $this->submission->enquiryType->label(),
                'subject' => $this->submission->subject,
            ], 'en'),
        );
    }

    protected function template(): string
    {
        return 'contact-received';
    }

    /**
     * @return array<string, mixed>
     */
    protected function props(): array
    {
        return [
            'name' => $this->submission->name,
            'email' => $this->submission->email,
            'phoneDisplay' => app(PhoneDisplayFormatter::class)->format($this->submission->phone),
            'enquiryTypeLabel' => $this->submission->enquiryType->label(),
            'subject' => $this->submission->subject,
            'message' => $this->submission->message,
            'submittedAt' => $this->submission->submittedAt->setTimezone((string) config('app.timezone'))->format('Y-m-d H:i:s T'),
        ];
    }
}
