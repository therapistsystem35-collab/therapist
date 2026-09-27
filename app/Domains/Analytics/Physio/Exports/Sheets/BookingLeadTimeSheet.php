<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Exports\Sheets;

use App\Domains\Analytics\Physio\Exports\Concerns\AbstractAnalyticsSheet;
use Illuminate\Support\Str;

/**
 * Booking lead time: how far ahead appointments dated in the period were
 * booked (see AnalyticsService::getBookingLeadTime()).
 *
 * A reschedule overwrites the date, so lead time is measured to the
 * appointment's current date. Backdated rows — logged after the appointment
 * happened — are excluded from the distribution and reported on their own.
 */
final class BookingLeadTimeSheet extends AbstractAnalyticsSheet
{
    /**
     * @param  array<string, mixed>  $bookingLeadTime
     */
    public function __construct(
        private readonly array $bookingLeadTime,
    ) {}

    protected function sectionTitle(): string
    {
        return 'Booking Lead Time';
    }

    public function title(): string
    {
        return 'Booking Lead Time';
    }

    protected function columnCount(): int
    {
        return 2;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Label', 'Value'];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $median = $this->bookingLeadTime['median_days'] ?? null;
        $sameDayShare = $this->bookingLeadTime['same_day_share'] ?? null;

        $rows = [
            [
                'Median lead time',
                $median !== null
                    ? $median.' '.Str::plural('day', (int) $median)
                    : 'No bookings in period',
            ],
            ['Booked same day', $sameDayShare !== null ? $sameDayShare.'%' : '—'],
            ['Bookings counted', (int) ($this->bookingLeadTime['total'] ?? 0)],
            ['Logged after the fact, excluded', (int) ($this->bookingLeadTime['backdated'] ?? 0)],
            ['', ''],
            ['Lead time', 'Bookings'],
        ];

        foreach ($this->bookingLeadTime['labels'] ?? [] as $i => $label) {
            $rows[] = [
                $label,
                $this->bookingLeadTime['counts'][$i] ?? 0,
            ];
        }

        return $this->sanitizeExportRows($rows, [0, 1]);
    }

    /**
     * @return list<int>
     */
    protected function secondaryHeaderRows(): array
    {
        // Four summary rows from row 3, then a spacer, then the series header.
        return [8];
    }
}
