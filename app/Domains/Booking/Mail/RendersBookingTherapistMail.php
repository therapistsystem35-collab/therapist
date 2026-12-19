<?php

declare(strict_types=1);

namespace App\Domains\Booking\Mail;

/**
 * The React Email template and props the three therapist booking emails share
 * (resources/js/mail/BookingTherapistMail.tsx). The using class sets KIND.
 */
trait RendersBookingTherapistMail
{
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
