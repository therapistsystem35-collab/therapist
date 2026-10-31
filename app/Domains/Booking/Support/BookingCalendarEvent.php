<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use Carbon\CarbonImmutable;

/**
 * A confirmed appointment as a calendar entry: a Google Calendar link and an .ics file (RFC 5545).
 * Times are absolute instants, written in UTC, so every calendar shows them in its own zone.
 */
final readonly class BookingCalendarEvent
{
    public function __construct(
        /** Stable per booking, so importing the file twice updates one entry (with a higher SEQUENCE). */
        public string $uid,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public string $title,
        public string $location,
        /** Grows with every change to the appointment, so a calendar replaces the entry it imported earlier. */
        public int $sequence = 0,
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

    public function ics(): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//TheraLink//Online booking//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$this->escape($this->uid),
            'DTSTAMP:'.$this->utc(CarbonImmutable::now()),
            'SEQUENCE:'.max(0, $this->sequence),
            'DTSTART:'.$this->utc($this->start),
            'DTEND:'.$this->utc($this->end),
            'SUMMARY:'.$this->escape($this->title),
            'LOCATION:'.$this->escape($this->location),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(fn (string $line): string => $this->fold($line), $lines))."\r\n";
    }

    private function utc(CarbonImmutable $instant): string
    {
        return $instant->utc()->format('Ymd\THis\Z');
    }

    private function escape(string $text): string
    {
        $text = (string) preg_replace('/\s+/u', ' ', trim($text));

        return str_replace(['\\', ';', ','], ['\\\\', '\;', '\,'], $text);
    }

    /**
     * Lines longer than 75 octets continue on the next line after a space (RFC 5545 3.1), never
     * splitting a multibyte character.
     */
    private function fold(string $line): string
    {
        $out = '';
        $current = '';

        foreach (mb_str_split($line) as $char) {
            if (strlen($current.$char) > 75) {
                $out .= $current."\r\n ";
                $current = '';
            }

            $current .= $char;
        }

        return $out.$current;
    }
}
