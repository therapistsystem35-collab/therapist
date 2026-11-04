<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

use RuntimeException;

final class PhysiotherapyCaseCauses
{
    private const DATA_PATH = 'data/case-causes.json';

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
            throw new RuntimeException('Physiotherapy case causes data file is missing: '.self::DATA_PATH);
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded) || ! array_key_exists('causes', $decoded) || ! is_array($decoded['causes'])) {
            throw new RuntimeException('Physiotherapy case causes data file must contain a JSON object with a causes array.');
        }

        $unique = [];

        foreach ($decoded['causes'] as $item) {
            if (! is_string($item)) {
                throw new RuntimeException('Each physiotherapy case cause must be a string.');
            }

            $trimmed = trim($item);
            if ($trimmed === '') {
                continue;
            }

            $unique[$trimmed] = true;
        }

        $values = array_keys($unique);

        if ($values === []) {
            throw new RuntimeException('Physiotherapy case causes data file must not be empty.');
        }

        return $values;
    }
}
