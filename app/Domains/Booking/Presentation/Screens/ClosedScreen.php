<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingContactLinks;
use App\Domains\Users\Models\User;

/**
 * A real link whose therapist is not taking online bookings right now: the clinic phone, or one phone per location when they differ.
 */
final class ClosedScreen
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly BookingHeaderData $headers,
    ) {}

    /**
     * @param  string  $kind  'off', 'paused' or 'unavailable' (BookingPageStatusService::closedKind)
     * @return array<string, mixed>
     */
    public function present(User $therapist, string $kind = 'off'): array
    {
        $contacts = [];

        foreach ($this->pages->closedContacts($therapist) as $contact) {
            $call = BookingContactLinks::tel($contact['phone']);

            if ($call !== null) {
                $contacts[] = [...$contact, 'call' => $call, 'whatsApp' => BookingContactLinks::whatsApp($contact['phone'])];
            }
        }

        $single = count($contacts) === 1 && $contacts[0]['name'] === null ? $contacts[0]['phone'] : null;

        return [
            'therapist' => BookingScreenParts::displayTherapist($therapist),
            'closedKind' => $kind,
            'clinicPhone' => $single ?? '',
            ...(count($contacts) > 1 ? ['contacts' => $contacts] : []),
            ...BookingScreenParts::closing($therapist, $this->headers->auto($therapist), $single),
        ];
    }
}
