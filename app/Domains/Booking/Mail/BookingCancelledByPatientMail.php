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
 * Therapist email, spec 12.1. Queued, retried, and a final failure lands in failed_jobs, so a mail
 * outage never touches the booking (edge 30). The body carries the patient name, date, time,
 * duration, location, new or returning, and one button. Never a phone, file number or other identity data
 * (spec 12.1.3, 15.4.9).
 */
final class BookingCancelledByPatientMail extends Mailable implements ShouldQueue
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
        public readonly string $therapistName,
        public readonly string $patientName,
        public readonly string $dateLabel,
        public readonly string $timeLabel,
        public readonly int $durationMin,
        public readonly string $locationName,
        public readonly bool $returning,
        public readonly string $buttonUrl,
        string $locale,
    ) {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('booking_mail.cancelled.subject', ['patient' => $this->patientName, 'date' => $this->dateLabel, 'time' => $this->timeLabel], $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.booking-therapist', text: 'mail.booking-therapist-text', with: ['kind' => 'cancelled']);
    }
}
