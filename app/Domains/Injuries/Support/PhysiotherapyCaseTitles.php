<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

use RuntimeException;

final class PhysiotherapyCaseTitles
{
    private const DATA_PATH = 'data/physiotherapy_case_titles.json';

    /** @var list<string>|null */
    private static ?array $values = null;

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        if (self::$values === null) {
            self::$values = self::loadValues();
        }

        return self::$values;
    }

    /**
     * @return list<string>
     */
    private static function loadValues(): array
    {
        $path = database_path(self::DATA_PATH);

        if (! is_readable($path)) {
            throw new RuntimeException('Physiotherapy case titles data file is missing: '.self::DATA_PATH);
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Physiotherapy case titles data file must contain a JSON array.');
        }

        $unique = [];

        foreach ($decoded as $item) {
            if (! is_string($item)) {
                throw new RuntimeException('Each physiotherapy case title must be a string.');
            }

            $trimmed = trim($item);
            if ($trimmed === '') {
                continue;
            }

            $unique[$trimmed] = true;
        }

        $values = array_keys($unique);

        if ($values === []) {
            throw new RuntimeException('Physiotherapy case titles data file must not be empty.');
        }

        return $values;
    }
}
