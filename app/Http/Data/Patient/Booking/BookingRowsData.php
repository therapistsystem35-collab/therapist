<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/** GET /api/patient/booking/mine: the viewer's online bookings and their dependants'. */
final class BookingRowsData extends Data
{
    /**
     * @param  list<BookingRowData>  $rows
     */
    public function __construct(
        public array $rows,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows  see BookingRowData::forRow
     */
    public static function forViewer(array $rows, string $viewerName, Request $request): self
    {
        $ownName = trim($viewerName);

        return new self(array_map(static fn (array $row): BookingRowData => BookingRowData::forRow($row, $ownName, $request), $rows));
    }
}
