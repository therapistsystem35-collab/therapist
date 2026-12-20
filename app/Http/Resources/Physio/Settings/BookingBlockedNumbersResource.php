<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingBlockedPhone;
use Illuminate\Support\Collection;

/**
 * The read only blocked numbers of the Booking tab: the therapist's own rows and the ones that block
 * everyone. A row is an encrypted id, the last three digits of the number, the day it was blocked and
 * whether it covers every therapist. Never the number, never who blocked it.
 */
final class BookingBlockedNumbersResource
{
    /**
     * @param  Collection<int, BookingBlockedPhone>  $rows
     * @return list<array{id: string, hint: string, blocked_on: string, everyone: bool}>
     */
    public static function rows(Collection $rows): array
    {
        return $rows->map(static fn (BookingBlockedPhone $row): array => [
            'id' => EncryptedId::encode((int) $row->id),
            'hint' => (string) ($row->phone_hint ?? ''),
            'blocked_on' => $row->created_at?->toDateString() ?? '',
            'everyone' => $row->therapist_id === null,
        ])->values()->all();
    }
}
