<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingBlockedPhone;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A number the administrator blocked from online booking: the last digits and the day, never the number. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BookingBlockedNumberData extends Data
{
    public function __construct(
        public string $id,
        public string $hint,
        /** Y-m-d */
        public string $blockedOn,
        /** Blocked for every clinic. */
        public bool $everyone,
    ) {}

    public static function forRow(BookingBlockedPhone $row): self
    {
        return new self(
            id: EncryptedId::encode((int) $row->id),
            hint: (string) ($row->phone_hint ?? ''),
            blockedOn: $row->created_at?->toDateString() ?? '',
            everyone: $row->therapist_id === null,
        );
    }
}
