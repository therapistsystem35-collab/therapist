<?php

declare(strict_types=1);

namespace App\Domains\Booking\Mail;

/** The patient cancelled a booking. See BookingTherapistMail. */
final class BookingCancelledByPatientMail extends BookingTherapistMail
{
    protected const KIND = 'cancelled';
}
