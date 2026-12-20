<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

/**
 * The patient's answer to "Who is this appointment for?". A hint only: the therapist decides.
 */
enum BookingForWhom: string
{
    case Me = 'me';
    case Child = 'child';
    case Parent = 'parent';
    case Other = 'other';

    public function label(?string $locale = null): string
    {
        return __('booking.for_whom.'.$this->value, [], $locale);
    }
}
