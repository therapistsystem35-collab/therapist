<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Shared JSON string-catalog loader for exercise body areas, target muscles, and difficulty levels.
 */
abstract class ExerciseJsonCatalog
{
    /** @var array<class-string, list<string>> */
    private static array $valuesByClass = [];

    abstract protected static function dataPath(): string;

    /** Plural label for the catalog (e.g. "body areas") — used in missing/empty file errors. */
    abstract protected static function catalogLabel(): string;

    /** Singular item label (e.g. "body area") — used in per-entry type errors. */
    abstract protected static function catalogItemLabel(): string;

    public static function label(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        return Str::of($trimmed)->replace('_', ' ')->title()->toString();
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        $class = static::class;

        if (! isset(self::$valuesByClass[$class])) {
            self::$valuesByClass[$class] = static::loadValues();
        }

        return self::$valuesByClass[$class];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (string $value): array => [
                'value' => $value,
                'label' => static::label($value),
            ],
            static::values(),
        );
    }

    /**
     * @return list<string>
     */
    public static function physioValidationValues(): array
    {
        return [...static::values(), 'Not specified'];
    }

    /**
     * @param  list<string>  $extra
     * @return list<string>
     */
    public static function mergeWithExtras(array $extra): array
    {
        $merged = [];

        foreach (static::values() as $value) {
            $merged[$value] = true;
        }

        foreach ($extra as $value) {
            $trimmed = trim($value);
            if ($trimmed !== '') {
                $merged[$trimmed] = true;
            }
        }

        $keys = array_keys($merged);
        $presetOrder = array_flip(static::values());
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
        $relativePath = static::dataPath();
        $path = database_path($relativePath);
        $label = static::catalogLabel();
        $itemLabel = static::catalogItemLabel();

        if (! is_readable($path)) {
            throw new RuntimeException("Exercise {$label} data file is missing: {$relativePath}");
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw new RuntimeException("Exercise {$label} data file must contain a JSON array.");
        }

        $values = [];

        foreach ($decoded as $item) {
            if (! is_string($item)) {
                throw new RuntimeException("Each exercise {$itemLabel} must be a string.");
            }

            $trimmed = trim($item);
            if ($trimmed === '') {
                continue;
            }

            $values[] = $trimmed;
        }

        if ($values === []) {
            throw new RuntimeException("Exercise {$label} data file must not be empty.");
        }

        return $values;
    }
}
