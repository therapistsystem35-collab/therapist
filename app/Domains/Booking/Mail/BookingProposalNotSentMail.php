<?php

declare(strict_types=1);

namespace App\Domains\Booking\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Therapist email: the time proposed to a patient was taken before the message went out, so nothing was sent and the
 * request waits for a decision. Plain text only, no patient identity beyond the name already in the subject line.
 */
final class BookingProposalNotSentMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function __construct(
        public readonly string $subjectLine,
        public readonly string $line,
        public readonly string $buttonLabel,
        public readonly string $buttonUrl,
        string $locale,
    ) {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        $dir = $this->locale === 'ar' ? 'rtl' : 'ltr';

        return new Content(htmlString: sprintf(
            '<div dir="%s" style="font-family:sans-serif;font-size:15px;line-height:1.5"><p>%s</p><p><a href="%s">%s</a></p></div>',
            $dir,
            e($this->line),
            e($this->buttonUrl),
            e($this->buttonLabel),
        ));
    }
}
