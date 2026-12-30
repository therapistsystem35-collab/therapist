<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\IcfChart;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One ICF chart of a case: its date, title, notes and the items of its six boxes in order. */
#[MapOutputName(SnakeCaseMapper::class)]
final class IcfChartData extends Data
{
    /**
     * @param  list<IcfItemData>  $items
     */
    public function __construct(
        public string $id,
        /** Y-m-d */
        public string $chartDate,
        public ?string $title,
        public ?string $notes,
        public array $items,
        /** Who created it, or null when that account is gone. */
        public ?string $authorName,
        /** ISO 8601 */
        public ?string $updatedAt,
    ) {}

    public static function forChart(IcfChart $chart): self
    {
        return new self(
            id: EncryptedId::encode($chart->id),
            chartDate: $chart->chart_date->format('Y-m-d'),
            title: $chart->title,
            notes: $chart->notes,
            items: array_map(static fn (array $item): IcfItemData => IcfItemData::fromItem($item), $chart->cleanItems()),
            authorName: $chart->author?->fullName(),
            updatedAt: $chart->updated_at?->toIso8601String(),
        );
    }
}
