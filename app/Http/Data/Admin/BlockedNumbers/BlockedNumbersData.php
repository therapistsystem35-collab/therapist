<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\BlockedNumbers;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingBlockedPhone;
use App\Domains\Users\Models\User;
use App\Http\Data\Shared\NamedOptionData;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/** GET /api/admin/blocked-numbers: the blocked numbers, and the therapists a block can be limited to. */
final class BlockedNumbersData extends Data
{
    /**
     * @param  list<BlockedNumberData>  $numbers
     * @param  list<NamedOptionData>  $therapists
     */
    public function __construct(
        public array $numbers,
        public array $therapists,
    ) {}

    /**
     * @param  Collection<int, BookingBlockedPhone>  $rows
     * @param  Collection<int, User>  $therapists
     */
    public static function forRows(Collection $rows, Collection $therapists): self
    {
        return new self(
            numbers: $rows->map(static fn (BookingBlockedPhone $row): BlockedNumberData => BlockedNumberData::forRow($row))->values()->all(),
            therapists: $therapists->map(static fn (User $user): NamedOptionData => new NamedOptionData(
                id: EncryptedId::encode((int) $user->id),
                name: (string) $user->fullName(),
            ))->values()->all(),
        );
    }
}
