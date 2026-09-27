<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use Illuminate\Support\Str;
use RuntimeException;

final class ExerciseBodyAreas
{
    private const DATA_PATH = 'data/exercise-body-areas.json';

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
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (string $value): array => [
                'value' => $value,
                'label' => self::label($value),
            ],
            self::values(),
        );
    }

    public static function label(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        return match ($trimmed) {
            'jaw_tmj' => 'Jaw / TMJ',
            default => Str::of($trimmed)->replace('_', ' ')->title()->toString(),
        };
    }

    /**
     * @return list<string>
     */
    public static function physioValidationValues(): array
    {
        return [...self::values(), 'Not specified'];
    }

    /**
     * @param  list<string>  $extra
     * @return list<string>
     */
    public static function mergeWithExtras(array $extra): array
    {
        $merged = [];

        foreach (self::values() as $value) {
            $merged[$value] = true;
        }

        foreach ($extra as $value) {
            $trimmed = trim($value);
            if ($trimmed !== '') {
                $merged[$trimmed] = true;
            }
        }

        $keys = array_keys($merged);
        $presetOrder = array_flip(self::values());
        usort($keys, static function (string $a, string $b) use ($presetOrder): int {
            $aPreset = isset($presetOrder[$a]);
            $bPreset = isset($presetOrder[$b]);

            if ($aPreset && $bPreset) {
                return $presetOrder[$a] <=> $presetOrder[$b];
            }

            if ($aPreset) {
                return -1;
            }

            if ($bPreset) {
                return 1;
            }

            return strnatcasecmp($a, $b);
        });

        return $keys;
    }

    /**
     * @return list<string>
     */
    private static function loadValues(): array
    {
        $path = database_path(self::DATA_PATH);

        if (! is_readable($path)) {
            throw new RuntimeException('Exercise body areas data file is missing: '.self::DATA_PATH);
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Exercise body areas data file must contain a JSON array.');
        }

        $values = [];

        foreach ($decoded as $item) {
            if (! is_string($item)) {
                throw new RuntimeException('Each exercise body area must be a string.');
            }

            $trimmed = trim($item);
            if ($trimmed === '') {
                continue;
            }

            $values[] = $trimmed;
        }

        if ($values === []) {
            throw new RuntimeException('Exercise body areas data file must not be empty.');
        }

        return $values;
    }
}
