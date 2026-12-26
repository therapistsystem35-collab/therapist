<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/** What the accept dialog of one request shows: the lead line and the choices, none of them picked. */
final class BookingAcceptDialogData extends Data
{
    /**
     * @param  list<BookingAcceptChoiceData>  $choices
     * @param  list<ValueLabelData>  $relationships
     */
    public function __construct(
        /** BookingAcceptOptions situation: ready, files, account, removed_file, staff_account, new_file_only, ... */
        public string $situation,
        public string $lead,
        #[DataCollectionOf(BookingAcceptChoiceData::class)]
        public array $choices,
        public string $name,
        public string $guardianName,
        #[DataCollectionOf(ValueLabelData::class)]
        public array $relationships,
    ) {}
}
