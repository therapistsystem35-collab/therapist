<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Mail;

use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionData;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ContactFormReceived extends Mailable
{
    public function __construct(
        public readonly ContactSubmissionData $submission,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address'),
                (string) config('mail.from.name'),
            ),
            replyTo: [new Address($this->submission->email, $this->submission->name)],
            subject: '[TheraLink Contact] '.$this->submission->enquiryType->label()
                .' — '.$this->submission->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.contact-form-received',
            text: 'mail.contact-form-received-text',
        );
    }
}
