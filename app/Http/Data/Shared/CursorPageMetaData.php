<?php

declare(strict_types=1);

namespace App\Http\Data\Shared;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Where a cursor page of rows sits (the same keys as CursorPageMeta). */
#[MapOutputName(SnakeCaseMapper::class)]
final class CursorPageMetaData extends Data
{
    public function __construct(
        public int $perPage,
        public ?string $nextCursor,
        public ?string $prevCursor,
        public bool $hasMore,
    ) {}

    /** @param  CursorPaginator<int, mixed>  $page */
    public static function forPage(CursorPaginator $page): self
    {
        return new self(
            perPage: (int) $page->perPage(),
            nextCursor: $page->nextCursor()?->encode(),
            prevCursor: $page->previousCursor()?->encode(),
            hasMore: $page->hasMorePages(),
        );
    }
}
