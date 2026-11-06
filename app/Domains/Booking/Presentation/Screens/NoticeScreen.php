<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Therapists\Models\TherapistLocation;

/**
 * One message with the clinic phone: closed, blocked, a limit, the link paused, too many attempts. The
 * React page picks the copy by `kind` and fills it from `replace`.
 */
final class NoticeScreen
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly BookingHeaderData $headers,
    ) {}

    /**
     * @param  array<string, int|string>  $replace
     * @param  bool  $switchable  answered straight from a post: the language switch goes to /screen
     * @return array<string, mixed>
     */
    public function present(BookingFlowContext $flow, ?TherapistLocation $location, string $kind, array $replace = [], bool $switchable = false): array
    {
        $clinicPhone = $this->pages->clinicPhoneInternational($flow->therapist, $location);

        return [
            'slug' => $flow->slug,
            'therapist' => BookingScreenParts::displayTherapist($flow->therapist),
            'kind' => $kind,
            'replace' => $replace,
            'clinicPhone' => $clinicPhone,
            ...($switchable ? ['switchUrl' => route('booking.public.screen', ['slug' => $flow->slug], false)] : []),
            ...BookingScreenParts::closing($flow->therapist, $this->headers->auto($flow->therapist), $clinicPhone),
        ];
    }
}
