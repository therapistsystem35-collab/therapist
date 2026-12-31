<?php

declare(strict_types=1);

namespace App\Domains\Booking\Mail;

/** A patient asked for a booking. See BookingTherapistMail. */
final class BookingRequestMail extends BookingTherapistMail
{
    protected const KIND = 'request';
}
