<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Booking\DTO\SlotData;

/**
 * Result of one day's evaluation: the slots, why the whole day is closed (if
 * it is), and how many candidate start times each rule rejected.
 */
final readonly class AvailabilityDiagnostics
{
    public const string CLOSED_FEATURE_OFF = 'feature_off';

    public const string CLOSED_NO_SETTINGS = 'no_settings';

    public const string CLOSED_BOOKING_OFF = 'booking_off';

    public const string CLOSED_LOCKED_OUT = 'subscription_locked_out';

    public const string CLOSED_LOCATION = 'location_not_bookable';

    public const string CLOSED_DATE_RANGE = 'outside_date_range';

    public const string CLOSED_NO_HOURS = 'no_working_hours';

    public const string CLOSED_DAILY_CAP = 'daily_cap_reached';

    public const string CLOSED_BAD_INPUT = 'invalid_input';

    public const string REJECT_DST_GAP = 'dst_gap';

    public const string REJECT_DST_TRANSITION = 'dst_transition';

    public const string REJECT_RANGE = 'does_not_fit_range';

    public const string REJECT_NOTICE = 'min_notice';

    public const string REJECT_BLOCK = 'block';

    public const string REJECT_OTHER_LOCATION = 'busy_elsewhere';

    public const string REJECT_CAPACITY = 'capacity';

    // Why one asked-for time cannot be booked (AvailabilityService::refusal), for the patient's message.
    public const string REFUSAL_INVALID = 'invalid';

    public const string REFUSAL_PAST = 'past';

    public const string REFUSAL_TOO_SOON = 'too_soon';

    public const string REFUSAL_TOO_FAR = 'too_far';

    public const string REFUSAL_OUTSIDE_HOURS = 'outside_hours';

    public const string REFUSAL_TAKEN = 'taken';

    /**
     * @param  list<SlotData>  $slots
     * @param  array<string, int>  $rejected  rule => count
     */
    public function __construct(
        public array $slots,
        public ?string $closedReason,
        public array $rejected,
    ) {}

    public static function closed(string $reason): self
    {
        return new self([], $reason, []);
    }
}
