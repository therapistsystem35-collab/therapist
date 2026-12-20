<?php

declare(strict_types=1);

namespace App\Domains\Booking\Mail;

use App\Core\Mail\ReactMailable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Therapist email: the time proposed to a patient was taken before the message went out, so nothing was sent and the
 * request waits for a decision. One line and one button (resources/js/mail/BookingNoticeMail.tsx), no patient identity
 * beyond the name already in the subject line.
 */
final class BookingProposalNotSentMail extends ReactMailable implements ShouldQueue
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

    protected function template(): string
    {
        return 'booking-notice';
    }

    /**
     * @return array<string, mixed>
     */
    protected function props(): array
    {
        return [
            'title' => $this->subjectLine,
            'line' => $this->line,
            'buttonLabel' => $this->buttonLabel,
            'buttonUrl' => $this->buttonUrl,
        ];
    }
}
