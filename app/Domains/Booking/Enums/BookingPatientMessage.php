<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

use App\Domains\Automation\Enums\WhatsAppTemplate;

/**
 * What the patient is told on WhatsApp about their online booking. Each has its own Meta template.
 */
enum BookingPatientMessage: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Changed = 'changed';
    case Cancelled = 'cancelled';
    case TimeProposed = 'time_proposed';

    public function template(): WhatsAppTemplate
    {
        return match ($this) {
            self::Accepted => WhatsAppTemplate::BookingAccepted,
            self::Rejected => WhatsAppTemplate::BookingRejected,
            self::Changed => WhatsAppTemplate::BookingChanged,
            self::Cancelled => WhatsAppTemplate::BookingCancelled,
            self::TimeProposed => WhatsAppTemplate::BookingTimeProposed,
        };
    }

    /** The message is about a place to go to: it carries the address and the map button. */
    public function showsPlace(): bool
    {
        return $this === self::Accepted || $this === self::Changed;
    }
}
