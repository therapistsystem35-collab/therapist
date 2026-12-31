<?php

declare(strict_types=1);

namespace App\Support\Database;

use InvalidArgumentException;

/**
 * Builds `CASE <key> WHEN <id> THEN <value> ... END` for writing a different integer to each row in one UPDATE
 * (reordering lists) instead of one UPDATE per row. Keys and values are cast to int, so the SQL carries no input text.
 * Rows of the UPDATE that are not in the map get NULL: always scope the query to the map's keys.
 */
final class IntCaseExpression
{
    /**
     * @param  string  $keyColumn  a column name written in code, never user input
     * @param  array<int, int>  $valueByKey
     */
    public static function sql(string $keyColumn, array $valueByKey): string
    {
        if ($valueByKey === []) {
            throw new InvalidArgumentException('IntCaseExpression needs at least one key.');
        }

        $whens = '';
        foreach ($valueByKey as $key => $value) {
            $whens .= ' WHEN '.(int) $key.' THEN '.(int) $value;
        }

        return "CASE {$keyColumn}{$whens} END";
    }
}
