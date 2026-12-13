<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingBlockedPhone;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The admin blocklist: each row with the number (or its last three digits for older rows), the reason,
 * who blocked it, when, and the therapist it covers (null: everyone). Plus the therapists to pick from.
 */
final class BookingBlockedNumbersResource extends JsonResource
{
    /**
     * @param  Collection<int, BookingBlockedPhone>  $rows
     * @param  Collection<int, User>  $therapists
     */
    public function __construct(Collection $rows, private readonly Collection $therapists)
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

        return [
            'numbers' => $rows->map(static fn (BookingBlockedPhone $row): array => [
                'id' => EncryptedId::encode((int) $row->id),
                'number' => $row->phone ?? '•••'.($row->phone_hint ?? ''),
                'reason' => (string) ($row->reason ?? ''),
                'therapist' => $row->therapist_id !== null ? (string) $row->therapist?->fullName() : null,
                'blocked_by' => (string) ($row->blocker?->fullName() ?? $row->therapist?->fullName() ?? ''),
                'blocked_at' => $row->created_at?->format('Y-m-d H:i') ?? '',
            ])->values()->all(),
            'therapists' => $this->therapists->map(static fn (User $user): array => [
                'id' => EncryptedId::encode((int) $user->id),
                'name' => (string) $user->fullName(),
            ])->values()->all(),
        ];
    }
}
