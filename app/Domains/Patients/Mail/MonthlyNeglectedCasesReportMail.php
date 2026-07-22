<?php

declare(strict_types=1);

namespace App\Domains\Patients\Mail;

use App\Core\Export\ExportBinary;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class MonthlyNeglectedCasesReportMail extends Mailable
{
    public function __construct(
        public readonly string $therapistName,
        public readonly CarbonImmutable $reportMonth,
        public readonly int $caseCount,
        public readonly ExportBinary $report,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address'),
                (string) config('mail.from.name'),
            ),
            subject: 'TheraLink neglected cases report — '.$this->reportMonth->format('F Y'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.monthly-neglected-cases-report',
            text: 'mail.monthly-neglected-cases-report-text',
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
}
