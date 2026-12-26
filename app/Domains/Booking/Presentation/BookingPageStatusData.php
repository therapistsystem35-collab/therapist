<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Services\BookingLinkPause;
use App\Domains\Booking\Services\BookingLinkStatsService;
use App\Domains\Booking\Services\BookingPageStatusService;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingNextAvailable;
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
        private readonly BookingPublicPageService $pages,
        private readonly AppointmentClock $clock,
    ) {}

    /**
     * @return array{state: string, tone: string, text: string, link_label: string|null, month_line: string, month: array{visits: int, bookings: int, waiting: int, declined: int, conversion: int|null, sources: list<array{key: string, visits: int}>}, paused: bool, next_available: string|null}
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
            BookingPageStatusService::PLATFORM_PAUSED => ['warning', 'status_platform_paused', null],
            default => ['warning', 'status_site_off', null],
        };
        $month = $this->stats->thisMonth((int) $therapist->id);

        $live = $state === BookingPageStatusService::LIVE;
        $paused = $live && $this->pause->isPaused((int) $therapist->id);
        $next = $live ? $this->pages->landingNextAvailable((int) $therapist->id, $paused ? [BookingPatientType::New] : [])['soonest'] : null;

        return [
            'state' => $state,
            'tone' => $tone,
            'text' => (string) __('booking.settings.'.$text),
            'link_label' => $link !== null ? (string) __('booking.settings.'.$link) : null,
            'month_line' => $this->monthLine($month),
            'month' => $month,
            'paused' => $paused,
            'next_available' => $next === null ? null : __('booking.landing.next_available_at', [
                'when' => BookingNextAvailable::when($next['date'], $next['time'], now($this->clock->practiceZone((int) $therapist->id))->toDateString()),
                'location' => $next['location']->name,
            ]),
        ];
    }

    /**
     * "This month: 12 people visited your link, 3 bookings from it." and, when any visitor carried a source,
     * " From Instagram 7, Facebook 3, Direct or WhatsApp 2." Counts only.
     *
     * @param  array{visits: int, bookings: int, sources: list<array{key: string, visits: int}>}  $month
     */
    private function monthLine(array $month): string
    {
        $line = (string) __('booking.settings.month_line', [
            'visits' => trans_choice('booking.settings.month_visits', $month['visits'], ['count' => number_format($month['visits'])]),
            'bookings' => trans_choice('booking.settings.month_bookings', $month['bookings'], ['count' => number_format($month['bookings'])]),
        ]);

        if ($month['sources'] === []) {
            return $line;
        }

        $parts = [];

        foreach ($month['sources'] as $source) {
            $parts[] = __('booking.settings.src_item', ['source' => __('booking.settings.src_'.$source['key']), 'count' => number_format($source['visits'])]);
        }

        return $line.' '.__('booking.settings.src_line', ['items' => implode(__('booking.settings.src_separator'), $parts)]);
    }
}
