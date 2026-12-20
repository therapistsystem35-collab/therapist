<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * `meta` of a page-of-rows answer that only needs "is there more" (lib/api/types.ts PageMeta).
 */
final class PageMeta
{
    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array{total: int, per_page: int, current_page: int, has_more: bool}
     */
    public static function of(LengthAwarePaginator $page): array
    {
        return self::make($page->total(), $page->perPage(), $page->currentPage(), $page->hasMorePages());
    }

    /**
     * For pages counted without a paginator.
     *
     * @return array{total: int, per_page: int, current_page: int, has_more: bool}
     */
    public static function make(int $total, int $perPage, int $currentPage, bool $hasMore): array
    {
        return [
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $currentPage,
            'has_more' => $hasMore,
        ];
    }
}
