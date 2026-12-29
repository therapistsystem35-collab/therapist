<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * The edit form of an open request. `fullName`/`bookingFor` are null for a returning patient, `date`/`time`
 * while a proposed time waits; `guardianName` is null when an account on the number is the guardian.
 */
final class BookingEditDetailsData extends Data
{
    /**
     * @param  list<ValueLabelData>  $options
     */
    public function __construct(
        public ?string $fullName,
        public ?string $bookingFor,
        #[DataCollectionOf(ValueLabelData::class)]
        public array $options,
        public ?string $date,
        public ?string $time,
        public ?string $guardianName,
        public ?string $guardianNote,
    ) {}
}
