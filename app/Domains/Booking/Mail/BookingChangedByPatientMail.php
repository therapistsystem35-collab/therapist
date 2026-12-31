<?php

declare(strict_types=1);

namespace App\Domains\Booking\Mail;

/** The patient changed a booking. See BookingTherapistMail. */
final class BookingChangedByPatientMail extends BookingTherapistMail
{
    protected const KIND = 'changed';
}
