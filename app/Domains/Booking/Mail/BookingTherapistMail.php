<?php

declare(strict_types=1);

namespace App\Domains\Booking\Mail;

use App\Core\Mail\ReactMailable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Therapist email, spec 12.1. Queued, retried, and a final failure lands in failed_jobs, so a mail
 * outage never touches the booking (edge 30). The body carries the patient name, date, time,
 * duration, location, new or returning, and one button. Never a phone, file number or other identity data
 * (spec 12.1.3, 15.4.9).
 *
 * One React Email template (resources/js/mail/BookingTherapistMail.tsx) for every kind; each subclass
 * sets KIND, which picks the template wording and the booking_mail.{KIND}.subject line.
 */
abstract class BookingTherapistMail extends ReactMailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    protected const KIND = '';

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
        /** @var list<string> the same patient's other changed bookings, merged into this email */
        public readonly array $moreLines = [],
    ) {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('booking_mail.'.static::KIND.'.subject', ['patient' => $this->patientName, 'date' => $this->dateLabel, 'time' => $this->timeLabel], $this->locale));
    }

    protected function template(): string
    {
        return 'booking-therapist';
    }

    /**
     * @return array<string, mixed>
     */
    protected function props(): array
    {
        return [
            'kind' => static::KIND,
            'therapistName' => $this->therapistName,
            'patientName' => $this->patientName,
            'dateLabel' => $this->dateLabel,
            'timeLabel' => $this->timeLabel,
            // Formatted here like the date and time, so Arabic keeps the digits the labels use.
            'durationLabel' => __('booking_mail.minutes', ['count' => $this->durationMin], $this->locale),
            'locationName' => $this->locationName,
            'returning' => $this->returning,
            'buttonUrl' => $this->buttonUrl,
            'moreLines' => $this->moreLines,
        ];
    }
}
