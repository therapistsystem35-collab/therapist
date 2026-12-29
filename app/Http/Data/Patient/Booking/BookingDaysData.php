<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use App\Domains\Booking\Support\BookingPatientDate;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/** GET /api/patient/booking/days: the days with a free time, labelled for the viewer. */
final class BookingDaysData extends Data
{
    /**
     * @param  list<BookingDayData>  $days
     */
    public function __construct(
        public array $days,
    ) {}

    /**
     * @param  list<string>  $days  Y-m-d
     */
    public static function forDays(array $days): self
    {
        return new self(array_map(static fn (string $day): BookingDayData => new BookingDayData(
            date: $day,
            label: BookingPatientDate::day(CarbonImmutable::parse($day)),
        ), $days));
    }
}
