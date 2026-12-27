<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\Exercises;

use App\Http\Resources\NumberedPageMeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The usage list's page; `capped` when the count stopped at the cap, `full_total` the real count. */
#[MapName(SnakeCaseMapper::class)]
final class ExerciseUsagePaginationData extends Data
{
    public function __construct(
        public int $total,
        public int $perPage,
        public int $currentPage,
        public int $lastPage,
        public ?int $from,
        public ?int $to,
        public bool $capped,
        public int $fullTotal,
    ) {}

    /** @param  LengthAwarePaginator<int, mixed>  $page */
    public static function forPage(LengthAwarePaginator $page, bool $capped, int $fullTotal): self
    {
        return self::from([...NumberedPageMeta::withRange($page), 'capped' => $capped, 'full_total' => $fullTotal]);
    }
}
