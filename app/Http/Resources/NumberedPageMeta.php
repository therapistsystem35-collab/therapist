<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * `meta` of a numbered-pages answer (lib/api/types.ts NumberedPageMeta).
 */
final class NumberedPageMeta
{
    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array{total: int, per_page: int, current_page: int, last_page: int}
     */
    public static function of(LengthAwarePaginator $page): array
    {
        return [
            'total' => $page->total(),
            'per_page' => $page->perPage(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
        ];
    }
}
