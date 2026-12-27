<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\System;

use App\Core\Support\ByteFormatter;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/storage: platform storage totals and one page of therapists. */
#[MapOutputName(SnakeCaseMapper::class)]
final class StorageOverviewData extends Data
{
    /**
     * @param  list<StorageRowData>  $therapists
     */
    public function __construct(
        public string $totalUsedLabel,
        public int $totalTherapists,
        public int $nearLimitCount,
        public int $atLimitCount,
        public array $therapists,
    ) {}

    /**
     * @param  array<string, mixed>  $stats  StorageService::getSystemStats()
     * @param  Collection<int, object>  $therapists
     */
    public static function forStats(array $stats, Collection $therapists): self
    {
        return new self(
            totalUsedLabel: ByteFormatter::compact((int) $stats['total_used_bytes']),
            totalTherapists: (int) $stats['total_therapists'],
            nearLimitCount: (int) $stats['near_limit_count'],
            atLimitCount: (int) $stats['at_limit_count'],
            therapists: $therapists->map(static fn (object $row): StorageRowData => StorageRowData::forRow($row))->values()->all(),
        );
    }
}
