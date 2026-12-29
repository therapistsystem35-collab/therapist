<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\BlockedNumbers;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingBlockedPhone;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A number blocked from online booking, for one clinic or (therapist null) for all. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BlockedNumberData extends Data
{
    public function __construct(
        public string $id,
        /** The number, or its last digits when only the hint is kept. */
        public string $number,
        public string $reason,
        public ?string $therapist,
        public string $blockedBy,
        /** Y-m-d H:i */
        public string $blockedAt,
    ) {}

    public static function forRow(BookingBlockedPhone $row): self
    {
        return new self(
            id: EncryptedId::encode((int) $row->id),
            number: $row->phone ?? '•••'.($row->phone_hint ?? ''),
            reason: (string) ($row->reason ?? ''),
            therapist: $row->therapist_id !== null ? (string) $row->therapist?->fullName() : null,
            blockedBy: (string) ($row->blocker?->fullName() ?? $row->therapist?->fullName() ?? ''),
            blockedAt: $row->created_at?->format('Y-m-d H:i') ?? '',
        );
    }
}
