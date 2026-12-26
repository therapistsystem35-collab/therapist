<?php

declare(strict_types=1);

namespace App\Http\Resources\Patient\Booking;

use App\Domains\Booking\Support\BookingPatientDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The days with a free time (`Y-m-d`), labelled in the page language. Empty when the location is not offered.
 *
 * @property list<string> $resource
 */
final class BookingDaysResource extends JsonResource
{
    /**
     * @param  list<string>  $days
     */
    public function __construct(array $days)
    {
        parent::__construct($days);
    }

    /**
     * @return array{days: list<array{date: string, label: string}>}
     */
    public function toArray(Request $request): array
    {
        return [
            'days' => array_map(static fn (string $day): array => [
                'date' => $day,
                'label' => BookingPatientDate::day(CarbonImmutable::parse($day)),
            ], $this->resource),
        ];
    }
}
