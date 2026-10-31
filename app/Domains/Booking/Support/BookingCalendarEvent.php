<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use Carbon\CarbonImmutable;

/**
 * A confirmed appointment as a Google Calendar link.
 * Times are absolute instants, written in UTC, so the calendar shows them in its own zone.
 */
final readonly class BookingCalendarEvent
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public string $title,
        public string $location,
    ) {}

    public function googleUrl(): string
    {
        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $this->title,
            'dates' => $this->utc($this->start).'/'.$this->utc($this->end),
            'location' => $this->location,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private function utc(CarbonImmutable $instant): string
    {
        return $instant->utc()->format('Ymd\THis\Z');
    }
}
