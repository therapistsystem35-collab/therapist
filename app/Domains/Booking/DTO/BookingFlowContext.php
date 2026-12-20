<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Support\BookingFlowState;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;

/**
 * One request on an active public booking link, resolved once before any step runs: the link's
 * therapist and settings, the picks so far, and the offered location the patient picked (null when
 * none is picked or it is no longer offered).
 */
final readonly class BookingFlowContext
{
    public function __construct(
        public string $slug,
        public int $therapistId,
        public User $therapist,
        public BookingSettings $settings,
        public BookingFlowState $state,
        public ?TherapistLocation $location,
        /** The practice's time zone. */
        public string $zone,
    ) {}
}
