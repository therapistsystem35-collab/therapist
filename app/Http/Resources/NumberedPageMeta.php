<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * `meta` of a numbered-pages answer (lib/api/types.ts NumberedPageMeta; `withRange` = RangePageMeta).
 */
final class NumberedPageMeta
{
    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array{total: int, per_page: int, current_page: int, last_page: int}
     */
    public static function of(LengthAwarePaginator $page): array
    {
        return self::make($page->total(), $page->perPage(), $page->currentPage(), $page->lastPage());
    }

    /**
     * NumberedPageMeta plus the 1-based row range of the page (`null` when the page is empty).
     *
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array{total: int, per_page: int, current_page: int, last_page: int, from: ?int, to: ?int}
     */
    public static function withRange(LengthAwarePaginator $page): array
    {
        return [
            ...self::of($page),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }

    /**
     * For pages counted without a paginator.
     *
     * @return array{total: int, per_page: int, current_page: int, last_page: int}
     */
    public static function make(int $total, int $perPage, int $currentPage, int $lastPage): array
    {
        return [
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $currentPage,
            'last_page' => $lastPage,
        ];
    }
}
