<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class PatientCaseReportMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $patientName,
        public readonly string $pdfData,
        public readonly string $filename,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your TheraLink case report');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.patient-case-report',
            text: 'mail.patient-case-report-text',
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn (): string => $this->pdfData,
                $this->filename,
            )->withMime('application/pdf'),
        ];
    }
}
