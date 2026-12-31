<?php

declare(strict_types=1);

namespace App\Domains\Booking\Mail;

/** A booking was confirmed. See BookingTherapistMail. */
final class BookingConfirmedMail extends BookingTherapistMail
{
    protected const KIND = 'confirmed';
}
