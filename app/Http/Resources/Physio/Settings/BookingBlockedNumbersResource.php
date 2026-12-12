<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingBlockedPhone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The blocked numbers of the Booking tab: `{blocked_numbers}`. Also the answer of unblocking one. A row is
 * an encrypted id, the last three digits of the number and the day it was blocked. Never the number.
 */
final class BookingBlockedNumbersResource extends JsonResource
{
    /**
     * @param  Collection<int, BookingBlockedPhone>  $rows
     */
    public function __construct(Collection $rows)
    {
        parent::__construct($rows);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, BookingBlockedPhone> $rows */
        $rows = $this->resource;

        return ['blocked_numbers' => self::rows($rows)];
    }

    /**
     * @param  Collection<int, BookingBlockedPhone>  $rows
     * @return list<array{id: string, hint: string, blocked_on: string}>
     */
    public static function rows(Collection $rows): array
    {
        return $rows->map(static fn (BookingBlockedPhone $row): array => [
            'id' => EncryptedId::encode((int) $row->id),
            'hint' => (string) ($row->phone_hint ?? ''),
            'blocked_on' => $row->created_at?->toDateString() ?? '',
        ])->values()->all();
    }
}
