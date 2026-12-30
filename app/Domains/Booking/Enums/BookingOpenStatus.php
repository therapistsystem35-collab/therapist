<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

/**
 * Why a therapist's online booking is open or closed (BookingOpenState::status). The value reaches the
 * physio Booking settings page as `state`, so never rename one.
 */
enum BookingOpenStatus: string
{
    case Live = 'live';

    /** BOOKING_ENABLED is off: online booking does not exist on this site. */
    case FlagOff = 'flag_off';

    /** Online booking paused for every therapist from the admin settings. */
    case PlatformPaused = 'platform_paused';

    /** The therapist's account is deactivated or gone. */
    case Inactive = 'inactive';

    /** The therapist switched online booking off, or never set it up. */
    case SwitchedOff = 'switched_off';

    case SubscriptionEnded = 'subscription_ended';

    /** The therapist's plan does not include online booking. */
    case NotOnPlan = 'not_on_plan';

    /** Switched on, but no location is offered. */
    case NoLocation = 'no_location';

    /** Switched on, but an offered location has no working hours. */
    case NoHours = 'no_hours';

    /**
     * What a patient is told on the closed page: 'off' (switched off, deactivated or subscription ended,
     * never told apart), 'paused' (the platform paused online booking: back soon) or 'unavailable'.
     * Null for Live. NoHours is decided in BookingOpenState::closedKind: a link with hours at one
     * offered location stays open.
     */
    public function closedKind(): ?string
    {
        return match ($this) {
            self::Live => null,
            self::Inactive, self::SwitchedOff, self::SubscriptionEnded, self::NotOnPlan => 'off',
            self::PlatformPaused => 'paused',
            self::FlagOff, self::NoLocation, self::NoHours => 'unavailable',
        };
    }
}
