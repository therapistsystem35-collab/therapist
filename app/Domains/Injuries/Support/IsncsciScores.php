<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

/**
 * The ISNCSCI exam's levels and allowed values, as the isncsci package takes them. Scores are strings. A score may
 * carry a marker for an impairment not caused by the spinal cord injury: `*` (consider not normal) or `**` (consider
 * normal), but never on a normal score (sensory 2, motor 5).
 */
final class IsncsciScores
{
    public const SIDES = ['right', 'left'];

    public const SENSORY_LEVELS = [
        'C2', 'C3', 'C4', 'C5', 'C6', 'C7', 'C8',
        'T1', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'T8', 'T9', 'T10', 'T11', 'T12',
        'L1', 'L2', 'L3', 'L4', 'L5', 'S1', 'S2', 'S3', 'S4_5',
    ];

    public const MOTOR_LEVELS = ['C5', 'C6', 'C7', 'C8', 'T1', 'L2', 'L3', 'L4', 'L5', 'S1'];

    public const SENSORY_KINDS = ['light_touch', 'pin_prick'];

    public const BINARY = ['Yes', 'No', 'NT'];

    /** Every required entry: per side 28 light touch, 28 pin prick and 10 motor, plus the two anal observations. */
    public const REQUIRED_COUNT = 2 * (2 * 28 + 10) + 2;

    public static function isSensory(string $value): bool
    {
        return self::isScore($value, ['0', '1', '2'], '2');
    }

    public static function isMotor(string $value): bool
    {
        return self::isScore($value, ['0', '1', '2', '3', '4', '5'], '5');
    }

    /**
     * The scores kept as entered: known sides, kinds and levels only, blanks dropped (a blank is "not entered").
     *
     * @return array{right: array{motor: array<string, string>, light_touch: array<string, string>, pin_prick: array<string, string>}, left: array{motor: array<string, string>, light_touch: array<string, string>, pin_prick: array<string, string>}}
     */
    public static function normalize(mixed $scores): array
    {
        $out = [];
        foreach (self::SIDES as $side) {
            $sideScores = is_array($scores) && is_array($scores[$side] ?? null) ? $scores[$side] : [];
            $out[$side] = [
                'motor' => self::pick($sideScores['motor'] ?? null, self::MOTOR_LEVELS),
                'light_touch' => self::pick($sideScores['light_touch'] ?? null, self::SENSORY_LEVELS),
                'pin_prick' => self::pick($sideScores['pin_prick'] ?? null, self::SENSORY_LEVELS),
            ];
        }

        /** @var array{right: array{motor: array<string, string>, light_touch: array<string, string>, pin_prick: array<string, string>}, left: array{motor: array<string, string>, light_touch: array<string, string>, pin_prick: array<string, string>}} $out */
        return $out;
    }

    /**
     * The first entry of the raw request that is not allowed, as `side.kind.level` (or the part that is unknown),
     * or null when every entered value is allowed. Blank and null cells are "not entered" and pass.
     */
    public static function firstInvalid(mixed $scores): ?string
    {
        if (! is_array($scores)) {
            return 'scores';
        }
        foreach ($scores as $side => $kinds) {
            if (! in_array($side, self::SIDES, true) || ! is_array($kinds)) {
                return (string) $side;
            }
            foreach ($kinds as $kind => $levels) {
                $known = $kind === 'motor' ? self::MOTOR_LEVELS : (in_array($kind, self::SENSORY_KINDS, true) ? self::SENSORY_LEVELS : null);
                if ($known === null || ! is_array($levels)) {
                    return "{$side}.{$kind}";
                }
                foreach ($levels as $level => $value) {
                    if ($value === null || (is_string($value) && trim($value) === '')) {
                        continue;
                    }
                    $valid = in_array($level, $known, true) && is_string($value)
                        && ($kind === 'motor' ? self::isMotor(trim($value)) : self::isSensory(trim($value)));
                    if (! $valid) {
                        return "{$side}.{$kind}.{$level}";
                    }
                }
            }
        }

        return null;
    }

    /**
     * How many required entries are still empty.
     *
     * @param  array<string, array<string, array<string, string>>>  $scores  normalized
     */
    public static function remaining(array $scores, ?string $analContraction, ?string $analPressure): int
    {
        $entered = 0;
        foreach (self::SIDES as $side) {
            $entered += count($scores[$side]['motor'] ?? []);
            $entered += count($scores[$side]['light_touch'] ?? []);
            $entered += count($scores[$side]['pin_prick'] ?? []);
        }
        $entered += ($analContraction ?? '') !== '' ? 1 : 0;
        $entered += ($analPressure ?? '') !== '' ? 1 : 0;

        return self::REQUIRED_COUNT - $entered;
    }

    /**
     * @param  list<string>  $levels
     * @return array<string, string>
     */
    private static function pick(mixed $values, array $levels): array
    {
        if (! is_array($values)) {
            return [];
        }

        $out = [];
        foreach ($levels as $level) {
            $value = $values[$level] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $out[$level] = trim($value);
            }
        }

        return $out;
    }

    /** @param  list<string>  $grades */
    private static function isScore(string $value, array $grades, string $normal): bool
    {
        if ($value === 'NT' || in_array($value, $grades, true)) {
            return true;
        }

        foreach (['**', '*'] as $marker) {
            if (str_ends_with($value, $marker)) {
                $base = substr($value, 0, -strlen($marker));

                return $base !== $normal && ($base === 'NT' || in_array($base, $grades, true));
            }
        }

        return false;
    }
}
