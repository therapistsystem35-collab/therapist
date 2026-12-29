<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Domains\Booking\DTO\BookingLinkResolution;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Repositories\BookingSlugRepository;
use App\Domains\Booking\Services\BookingExpiryWatchdog;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Users\Models\User;

/**
 * Slug in the URL to what the page should do. Read only.
 *
 * A reset link and an unknown slug are the same answer, so a retired slug
 * cannot be told apart from a random one.
 */
final class ResolveBookingLinkAction
{
    public function __construct(
        private readonly BookingSettingsRepository $settings,
        private readonly BookingSlugRepository $slugs,
        private readonly BookingOpenState $openState,
        private readonly BookingExpiryWatchdog $watchdog,
    ) {}

    public function execute(string $slug): BookingLinkResolution
    {
        $this->watchdog->check();

        $live = $this->settings->findBySlug($slug);

        if ($live !== null) {
            $therapist = User::query()->find($live->therapist_id);

            if ($therapist === null) {
                return new BookingLinkResolution(BookingLinkResolution::INACTIVE);
            }

            return $this->openState->openSettings((int) $live->therapist_id) === null
                ? new BookingLinkResolution(BookingLinkResolution::CLOSED, $live, $therapist, $live->slug)
                : new BookingLinkResolution(BookingLinkResolution::ACTIVE, $live, $therapist, $live->slug);
        }

        $history = $this->slugs->findHistory($slug);

        if ($history !== null && $history->mode === BookingSlugHistory::MODE_REDIRECT) {
            $current = $this->settings->findForTherapist((int) $history->therapist_id);

            if ($current !== null) {
                return new BookingLinkResolution(BookingLinkResolution::REDIRECT, currentSlug: $current->slug);
            }
        }

        return new BookingLinkResolution(BookingLinkResolution::INACTIVE);
    }
}
