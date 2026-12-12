<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Settings;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingBlock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The upcoming time off of the Booking tab: `{blocks}`. Also the answer of adding or removing one.
 */
final class BookingBlocksResource extends JsonResource
{
    /**
     * @param  Collection<int, BookingBlock>  $blocks
     */
    public function __construct(Collection $blocks)
    {
        parent::__construct($blocks);
    }

    /**
     * @return array{blocks: list<array<string, mixed>>}
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, BookingBlock> $blocks */
        $blocks = $this->resource;

        return ['blocks' => self::rows($blocks)];
    }

    /**
     * @param  Collection<int, BookingBlock>  $blocks
     * @param  (callable(int): string)|null  $encodeLocation  Encodes a location id; defaults to EncryptedId::encode.
     * @return list<array{id: string, label: string, start_date: string|null, end_date: string|null, start_time: string|null, end_time: string|null, location_id: string|null}>
     */
    public static function rows(Collection $blocks, ?callable $encodeLocation = null): array
    {
        $encodeLocation ??= EncryptedId::encode(...);

        return $blocks
            ->map(fn (BookingBlock $block): array => [
                'id' => EncryptedId::encode((int) $block->id),
                'label' => (string) ($block->label ?? ''),
                'start_date' => $block->start_date?->toDateString(),
                'end_date' => $block->end_date?->toDateString(),
                'start_time' => $block->start_time !== null ? substr((string) $block->start_time, 0, 5) : null,
                'end_time' => $block->end_time !== null ? substr((string) $block->end_time, 0, 5) : null,
                'location_id' => $block->therapist_location_id !== null ? $encodeLocation((int) $block->therapist_location_id) : null,
            ])
            ->values()
            ->all();
    }
}
