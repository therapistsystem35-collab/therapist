<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Settings;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a time-off block runs into before it is saved (BookingBlockImpactService::preview()): the
 * appointments it overlaps and the waiting requests "Reject all" would reject.
 */
final class BookingBlockImpactResource extends JsonResource
{
    /**
     * @param  array{appointments: list<array<string, mixed>>, requests: list<array<string, mixed>>}  $preview
     */
    public function __construct(array $preview)
    {
        parent::__construct($preview);
    }

    /**
     * @return array{appointments: list<array<string, mixed>>, requests: list<array<string, mixed>>}
     */
    public function toArray(Request $request): array
    {
        /** @var array{appointments: list<array<string, mixed>>, requests: list<array<string, mixed>>} $preview */
        $preview = $this->resource;

        return [
            'appointments' => $preview['appointments'],
            'requests' => array_map(
                static fn (array $row): array => [...$row, 'id' => EncryptedId::encode((int) $row['id'])],
                $preview['requests'],
            ),
        ];
    }
}
