<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Contracts\Pagination\CursorPaginator;

/**
 * `meta` of a cursor-page answer (lib/api/types.ts CursorPageMeta). The cursors are opaque tokens the
 * client sends back as `cursor`; `prev_cursor` is null on the first page. Counts an endpoint needs go
 * in their own keys next to `meta`.
 */
final class CursorPageMeta
{
    /**
     * @param  CursorPaginator<int, mixed>  $page
     * @return array{per_page: int, next_cursor: ?string, prev_cursor: ?string, has_more: bool}
     */
    public static function of(CursorPaginator $page): array
    {
        return [
            'per_page' => (int) $page->perPage(),
            'next_cursor' => $page->nextCursor()?->encode(),
            'prev_cursor' => $page->previousCursor()?->encode(),
            'has_more' => $page->hasMorePages(),
        ];
    }
}
