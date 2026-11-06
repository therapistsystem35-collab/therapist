<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Pagination\Cursor;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The `cursor` query parameter of a cursor-paginated list. Empty is the first page; a value that is
 * not a cursor this app issued is a 422 on `cursor`.
 */
final class EncodedCursor
{
    public static function read(mixed $encoded): ?Cursor
    {
        if (! is_string($encoded) || $encoded === '') {
            return null;
        }

        try {
            $cursor = Cursor::fromEncoded($encoded);
        } catch (Throwable) {
            $cursor = null;
        }

        return $cursor ?? throw ValidationException::withMessages([
            'cursor' => 'That page is no longer available.',
        ]);
    }
}
