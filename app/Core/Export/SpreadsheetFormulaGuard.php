<?php

declare(strict_types=1);

namespace App\Core\Export;

final class SpreadsheetFormulaGuard
{
    /**
     * Prefix values that spreadsheet apps may interpret as formulas.
     *
     * @see https://owasp.org/www-community/attacks/CSV_Injection
     */
    public static function sanitize(?string $value): string
    {
        if ($value === null || $value === '') {
            return (string) $value;
        }

        $firstCharacter = $value[0];

        if (in_array($firstCharacter, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  list<int>  $textColumnIndexes  zero-based indexes of free-text columns
     * @return list<list<mixed>>
     */
    public static function sanitizeRows(array $rows, array $textColumnIndexes): array
    {
        if ($textColumnIndexes === []) {
            return $rows;
        }

        return array_map(
            static function (array $row) use ($textColumnIndexes): array {
                foreach ($textColumnIndexes as $columnIndex) {
                    if (! array_key_exists($columnIndex, $row)) {
                        continue;
                    }

                    $value = $row[$columnIndex];

                    if (is_string($value)) {
                        $row[$columnIndex] = self::sanitize($value);
                    }
                }

                return $row;
            },
            $rows,
        );
    }

    public static function sanitizeCell(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return self::sanitize($value);
    }
}
