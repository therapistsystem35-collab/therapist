<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

use App\Domains\Injuries\Exceptions\InvalidPhysicalAssessmentException;

final class PhysicalAssessmentMetrics
{
    /** @var list<string> */
    private const ROM_KEYS = [
        'neck',
        'shoulder',
        'elbow',
        'wrist',
        'hip',
        'knee',
        'ankle',
    ];

    /** @var list<string> */
    private const STRENGTH_KEYS = [
        'deltoid',
        'bicep',
        'tricep',
        'hamstring',
        'quadricep',
        'gastroc',
        'abd',
    ];

    private const ROM_MIN = 0;

    private const ROM_MAX = 360;

    private const STRENGTH_MIN = 0;

    private const STRENGTH_MAX = 5;

    private const PAIN_MIN = 0;

    private const PAIN_MAX = 10;

    /**
     * @return list<string>
     */
    public static function romKeys(): array
    {
        return self::ROM_KEYS;
    }

    /**
     * @return list<string>
     */
    public static function strengthKeys(): array
    {
        return self::STRENGTH_KEYS;
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function assertValidRomData(?array $data): void
    {
        if ($data === null || $data === []) {
            return;
        }

        self::assertSideNumericData($data, self::ROM_KEYS, self::ROM_MIN, self::ROM_MAX, 'ROM');
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function assertValidStrengthData(?array $data): void
    {
        if ($data === null || $data === []) {
            return;
        }

        self::assertSideNumericData($data, self::STRENGTH_KEYS, self::STRENGTH_MIN, self::STRENGTH_MAX, 'Strength');
    }

    public static function assertPainLevel(?int $painLevel): void
    {
        if ($painLevel === null) {
            return;
        }

        if ($painLevel < self::PAIN_MIN || $painLevel > self::PAIN_MAX) {
            throw new InvalidPhysicalAssessmentException(
                sprintf('Pain level must be between %d and %d.', self::PAIN_MIN, self::PAIN_MAX),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $allowedKeys
     */
    private static function assertSideNumericData(
        array $data,
        array $allowedKeys,
        float $min,
        float $max,
        string $label,
    ): void {
        foreach (array_keys($data) as $key) {
            if (! in_array($key, $allowedKeys, true)) {
                throw new InvalidPhysicalAssessmentException(
                    sprintf('%s data contains an unexpected key: %s.', $label, (string) $key),
                );
            }
        }

        foreach ($data as $key => $sides) {
            if (! is_array($sides)) {
                throw new InvalidPhysicalAssessmentException(
                    sprintf('%s entry for %s must be an array with left/right values.', $label, (string) $key),
                );
            }

            foreach (['left', 'right'] as $side) {
                if (! array_key_exists($side, $sides)) {
                    continue;
                }

                $value = $sides[$side];

                if ($value === null || $value === '') {
                    continue;
                }

                if (! is_numeric($value)) {
                    throw new InvalidPhysicalAssessmentException(
                        sprintf('%s %s value for %s must be numeric.', $label, $side, (string) $key),
                    );
                }

                $numeric = (float) $value;

                if ($numeric < $min || $numeric > $max) {
                    throw new InvalidPhysicalAssessmentException(
                        sprintf('%s %s value for %s must be between %s and %s.', $label, $side, (string) $key, (string) $min, (string) $max),
                    );
                }
            }
        }
    }
}
