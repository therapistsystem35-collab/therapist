<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingPhoneFormatter;
use App\Domains\Booking\Support\BookingRateLimits;

/**
 * Step 5: the six digit code sent to a new patient's phone (only with booking.otp_enabled).
 */
final class CodeScreen
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly BookingHeaderData $headers,
        private readonly BookingScreenParts $parts,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(BookingFlowContext $flow): array
    {
        $clinicPhone = $this->pages->clinicPhoneInternational($flow->therapist, $flow->location);

        return [
            'slug' => $flow->slug,
            'progress' => $this->parts->progress($flow, 'code'),
            'therapist' => BookingScreenParts::displayTherapist($flow->therapist),
            'headerMode' => 'chosen',
            'headerLocation' => BookingScreenParts::place($flow->location),
            'slot' => $this->parts->chosenSlot($flow),
            'maskedPhone' => self::maskPhone((string) $flow->state->phone()?->e164),
            'cooldown' => BookingRateLimits::cooldownSeconds(),
            'clinicPhone' => $clinicPhone,
            ...BookingScreenParts::closing($flow->therapist, $this->headers->chosen($flow->therapist, $flow->location), $clinicPhone),
        ];
    }

    /**
     * "+961 71 ••• 456": the country code and first group, then the last group. Short numbers hide the middle only.
     */
    private static function maskPhone(string $e164): ?string
    {
        $groups = explode(' ', BookingPhoneFormatter::international($e164));

        if ($e164 === '' || count($groups) < 2) {
            return null;
        }

        $last = array_pop($groups);

        return count($groups) >= 2 ? $groups[0].' '.$groups[1].' ••• '.$last : $groups[0].' •••'.substr($last, -3);
    }
}
