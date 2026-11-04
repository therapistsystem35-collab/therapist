<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Domains\Booking\Services\BookingLinkStatsService;
use App\Domains\Booking\Services\BookingPageStatusService;
use App\Domains\Users\Models\User;

/**
 * The status line and the monthly counts at the top of the Booking tab. Link targets are section keys
 * the page resolves itself, except the live page and the subscription page.
 */
final class BookingPageStatusData
{
    public function __construct(
        private readonly BookingPageStatusService $status,
        private readonly BookingLinkStatsService $stats,
    ) {}

    /**
     * @return array{state: string, tone: string, text: string, link_label: string|null, month_line: string}
     */
    public function for(User $therapist): array
    {
        $state = $this->status->statusFor($therapist);
        [$tone, $text, $link] = match ($state) {
            BookingPageStatusService::LIVE => ['success', 'status_live', 'status_live_link'],
            BookingPageStatusService::SWITCHED_OFF => ['warning', 'status_off', 'status_off_link'],
            BookingPageStatusService::SUBSCRIPTION_ENDED => ['danger', 'status_ended', 'status_ended_link'],
            BookingPageStatusService::NO_LOCATION => ['warning', 'status_no_location', 'status_no_location_link'],
            BookingPageStatusService::NO_HOURS => ['warning', 'status_no_hours', 'status_no_hours_link'],
            default => ['warning', 'status_site_off', null],
        };
        $month = $this->stats->thisMonth((int) $therapist->id);

        return [
            'state' => $state,
            'tone' => $tone,
            'text' => (string) __('booking.settings.'.$text),
            'link_label' => $link !== null ? (string) __('booking.settings.'.$link) : null,
            'month_line' => (string) __('booking.settings.month_line', [
                'visits' => trans_choice('booking.settings.month_visits', $month['visits'], ['count' => number_format($month['visits'])]),
                'bookings' => trans_choice('booking.settings.month_bookings', $month['bookings'], ['count' => number_format($month['bookings'])]),
            ]),
        ];
    }
}
