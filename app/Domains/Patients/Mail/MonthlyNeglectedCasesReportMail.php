<?php

declare(strict_types=1);

namespace App\Domains\Patients\Mail;

use App\Core\Export\ExportBinary;
use App\Core\Mail\ReactMailable;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The monthly neglected cases report to the therapist, with the PDF attached
 * (resources/js/mail/NeglectedReportMail.tsx). Always in English, as before.
 */
final class MonthlyNeglectedCasesReportMail extends ReactMailable
{
    public function __construct(
        public readonly string $therapistName,
        public readonly CarbonImmutable $reportMonth,
        public readonly int $caseCount,
        public readonly ExportBinary $report,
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
            subject: __('mail.neglected_report.subject', ['month' => $this->reportMonth->format('F Y')], 'en'),
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->report->contents, $this->report->fileName)
                ->withMime($this->report->mimeType),
        ];
    }

    protected function template(): string
    {
        return 'neglected-report';
    }

    /**
     * @return array<string, mixed>
     */
    protected function props(): array
    {
        return [
            'therapistName' => $this->therapistName,
            'monthLabel' => $this->reportMonth->format('F Y'),
            'caseCount' => $this->caseCount,
        ];
    }
}
