<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * Pattern C custom From/To. Both empty means no custom window.
 * One side, or From after To, is rejected. Period pills stay with the caller.
 */
final class CustomDateRange
{
    public const string INCOMPLETE_TITLE = 'Incomplete date range';

    public const string INCOMPLETE = 'Set both From and To dates, then click Apply — or use a period pill.';

    public const string INVERTED_TITLE = 'Invalid date range';

    public const string INVERTED = 'From date must be on or before To date.';

    /**
     * @return array{0: string, 1: string}
     */
    public static function requirePair(string $from, string $to): array
    {
        $from = trim($from);
        $to = trim($to);

        if ($from === '' && $to === '') {
            return ['', ''];
        }

        if ($from === '' || $to === '') {
            throw new CustomDateRangeException(self::INCOMPLETE_TITLE, self::INCOMPLETE);
        }

        if ($from > $to) {
            throw new CustomDateRangeException(self::INVERTED_TITLE, self::INVERTED);
        }

        return [$from, $to];
    }

    /**
     * A list filter drops a rejected pair instead of failing the request.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function optionalPair(string $from, string $to): array
    {
        try {
            [$from, $to] = self::requirePair($from, $to);
        } catch (CustomDateRangeException) {
            return [null, null];
        }

        if ($from === '') {
            return [null, null];
        }

        return [$from, $to];
    }
}
