<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * LIKE / ILIKE patterns built from user input. The input is escaped first, so a typed "%" or "_" is
 * matched literally instead of matching every row. Postgres uses "\" as the default LIKE escape
 * character, which is the one escaped here.
 */
final class Like
{
    /** "%term%" with the term's own %, _ and \ escaped. */
    public static function contains(string $term): string
    {
        return '%'.self::escape($term).'%';
    }

    public static function escape(string $term): string
    {
        return addcslashes($term, '%_\\');
    }
}
