<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Mail;

use App\Core\Mail\ReactMailable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The patient's case report, the PDF attached (resources/js/mail/CaseReportMail.tsx). Always in English, as before.
 */
final class PatientCaseReportMail extends ReactMailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $patientName,
        public readonly string $pdfData,
        public readonly string $filename,
    ) {
        $this->locale('en');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.case_report.subject', [], 'en'));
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

    protected function template(): string
    {
        return 'case-report-email';
    }

    /**
     * @return array<string, mixed>
     */
    protected function props(): array
    {
        return [
            'recipientName' => $this->recipientName,
            'patientName' => $this->patientName,
        ];
    }
}
