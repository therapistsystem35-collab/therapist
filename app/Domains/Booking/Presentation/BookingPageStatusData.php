<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Domains\Booking\Services\BookingLinkPause;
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
        private readonly BookingLinkPause $pause,
    ) {}

    /**
     * @return array{state: string, tone: string, text: string, link_label: string|null, month_line: string, month: array{visits: int, bookings: int, conversion: int|null, sources: list<array{key: string, visits: int}>}, paused: bool}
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
            'month_line' => $this->monthLine($month),
            'month' => $this->monthStats($month),
            'paused' => $state === BookingPageStatusService::LIVE && $this->pause->isPaused((int) $therapist->id),
        ];
    }

    /**
     * "This month: 12 visits to your link, 3 bookings and requests from it." and, when any visit carried a
     * source, " Visits by source: WhatsApp 7, Instagram 3, QR code 1, direct 1." (v1.8). Counts only.
     *
     * @param  array{visits: int, bookings: int, visits_by_src: array<string, int>, bookings_by_src: array<string, int>}  $month
     */
    private function monthLine(array $month): string
    {
        $line = (string) __('booking.settings.month_line', [
            'visits' => trans_choice('booking.settings.month_visits', $month['visits'], ['count' => number_format($month['visits'])]),
            'bookings' => trans_choice('booking.settings.month_bookings', $month['bookings'], ['count' => number_format($month['bookings'])]),
        ]);

        if ($month['visits_by_src'] === []) {
            return $line;
        }

        $parts = [];

        foreach ($month['visits_by_src'] as $src => $count) {
            $parts[] = __('booking.settings.src_item', ['source' => __('booking.settings.src_'.$src), 'count' => number_format($count)]);
        }

        return $line.' '.__('booking.settings.src_line', ['items' => implode(__('booking.settings.src_separator'), $parts)]);
    }

    /**
     * The month as numbers for the stat tiles. Conversion is bookings over visits as a rounded percent, null with no visits.
     *
     * @param  array{visits: int, bookings: int, visits_by_src: array<string, int>, bookings_by_src: array<string, int>}  $month
     * @return array{visits: int, bookings: int, conversion: int|null, sources: list<array{key: string, visits: int}>}
     */
    private function monthStats(array $month): array
    {
        $sources = [];

        foreach ($month['visits_by_src'] as $src => $count) {
            $sources[] = ['key' => (string) $src, 'visits' => $count];
        }

        return [
            'visits' => $month['visits'],
            'bookings' => $month['bookings'],
            'conversion' => $month['visits'] > 0 ? (int) round($month['bookings'] / $month['visits'] * 100) : null,
            'sources' => $sources,
        ];
    }
}
