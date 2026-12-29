<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Enums\BookingRejectReason;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * GET /api/physio/booking-requests: the open requests, the ones booked in the last days, the patients not
 * yet told about a clinic change, and the reject reasons. Ids leave encrypted.
 */
final class BookingRequestSheetData extends Data
{
    /**
     * @param  list<BookingRequestRowData>  $rows
     * @param  list<RecentBookingData>  $recent
     * @param  list<UntoldPatientData>  $untold
     * @param  list<ValueLabelData>  $reasons
     */
    public function __construct(
        #[DataCollectionOf(BookingRequestRowData::class)]
        public array $rows,
        #[DataCollectionOf(RecentBookingData::class)]
        public array $recent,
        #[DataCollectionOf(UntoldPatientData::class)]
        public array $untold,
        #[DataCollectionOf(ValueLabelData::class)]
        public array $reasons,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows  BookingRequestSheetService::rows()
     * @param  list<array<string, mixed>>  $recent  BookingRequestSheetService::recentlyBooked()
     * @param  list<array<string, mixed>>  $untold  BookingUntoldPatients::rows()
     */
    public static function forSheet(array $rows, array $recent = [], array $untold = []): self
    {
        return new self(
            rows: array_map(static fn (array $row): BookingRequestRowData => BookingRequestRowData::from(self::encodeRow($row)), $rows),
            recent: array_map(static fn (array $row): RecentBookingData => RecentBookingData::from($row), $recent),
            untold: array_map(static fn (array $row): UntoldPatientData => UntoldPatientData::from(['id' => EncryptedId::encode((int) $row['id'])] + $row), $untold),
            reasons: array_map(static fn (BookingRejectReason $reason): ValueLabelData => new ValueLabelData($reason->value, $reason->label()), BookingRejectReason::cases()),
        );
    }

    /**
     * The row's id, and a "book this file" choice's file id, leave encrypted.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function encodeRow(array $row): array
    {
        $row['id'] = EncryptedId::encode((int) $row['id']);
        $row['accept']['choices'] = array_map(static function (array $choice): array {
            if (str_starts_with((string) $choice['value'], 'book_file:')) {
                $choice['value'] = 'book_file:'.EncryptedId::encode((int) substr((string) $choice['value'], 10));
            }

            return $choice;
        }, $row['accept']['choices'] ?? []);

        return $row;
    }
}
