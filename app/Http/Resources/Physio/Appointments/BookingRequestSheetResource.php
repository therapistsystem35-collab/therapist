<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Appointments;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Enums\BookingRejectReason;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The booking requests drawer of the physio calendar: waiting requests and the reject reasons.
 * Request ids and `book_file:` choices go out encrypted.
 */
final class BookingRequestSheetResource extends JsonResource
{
    /**
     * @param  list<array<string, mixed>>  $rows  BookingRequestSheetService::rows()
     */
    public function __construct(array $rows)
    {
        parent::__construct($rows);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->resource;

        return [
            'rows' => array_map(self::row(...), $rows),
            'reasons' => array_map(static fn (BookingRejectReason $reason): array => [
                'value' => $reason->value,
                'label' => $reason->label(),
            ], BookingRejectReason::cases()),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function row(array $row): array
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
