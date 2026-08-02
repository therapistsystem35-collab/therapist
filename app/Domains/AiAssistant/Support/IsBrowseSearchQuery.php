<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * True when a search tool should browse/list instead of filtering by text.
 * Shared by any *search* tool that supports empty / "all" queries.
 */
final class IsBrowseSearchQuery
{
    /** @var list<string> */
    private const SENTINELS = ['*', 'all', 'list', 'any', '.'];

    public static function matches(string $query): bool
    {
        $normalized = mb_strtolower(trim($query));

        if ($normalized === '') {
            return true;
        }

        return in_array($normalized, self::SENTINELS, true);
    }
}
