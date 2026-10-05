<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Requests\ExerciseFormRules;

/**
 * Shared trim / empty / "Not specified" / boolean shaping for exercise form payloads.
 */
final class ExercisePayloadNormalizer
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function normalize(array $payload, bool $mapChoicesToNull = false): array
    {
        foreach (['name', 'desc'] as $key) {
            if (isset($payload[$key]) && is_string($payload[$key])) {
                $payload[$key] = trim($payload[$key]);
            }
        }

        $nullableTextKeys = $mapChoicesToNull
            ? ['desc', 'instructions', 'video_url', 'target_munscle', 'body_area', 'difficulety_klevel', 'equipment_needed']
            : ['desc', 'instructions', 'video_url', 'target_munscle', 'equipment_needed'];

        foreach ($nullableTextKeys as $key) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }
            if (! is_string($payload[$key])) {
                continue;
            }

            $trimmed = trim($payload[$key]);
            if ($trimmed === '' || ($mapChoicesToNull && $trimmed === ExerciseFormRules::NOT_SPECIFIED)) {
                $payload[$key] = null;
            } elseif ($mapChoicesToNull) {
                $payload[$key] = $trimmed;
            }
        }

        if (array_key_exists('is_active', $payload)) {
            $payload['is_active'] = self::booleanFrom($payload['is_active']);
        }

        if (array_key_exists('is_default', $payload)) {
            $payload['is_default'] = self::booleanFrom($payload['is_default']);
        }

        return $payload;
    }

    public static function choiceOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || $trimmed === ExerciseFormRules::NOT_SPECIFIED) {
            return null;
        }

        return $trimmed;
    }

    public static function trimmedOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function toCreateData(array $validated, ?int $userId, bool $isDefault): CreateExerciseData
    {
        return new CreateExerciseData(
            name: trim((string) $validated['name']),
            desc: self::trimmedOrNull(self::stringOrNull($validated, 'desc')),
            instructions: self::trimmedOrNull(self::stringOrNull($validated, 'instructions')),
            targetMuscle: self::choiceOrNull(self::stringOrNull($validated, 'target_munscle')),
            bodyArea: self::choiceOrNull(self::stringOrNull($validated, 'body_area')),
            difficultyLevel: self::choiceOrNull(self::stringOrNull($validated, 'difficulety_klevel')),
            equipmentNeeded: self::trimmedOrNull(self::stringOrNull($validated, 'equipment_needed')),
            videoUrl: self::trimmedOrNull(self::stringOrNull($validated, 'video_url')),
            userId: $userId,
            isActive: (bool) ($validated['is_active'] ?? true),
            isDefault: $isDefault,
        );
    }

    /**
     * A key missing from $validated is left unchanged by the update; a key that is
     * present (even null or empty) is written, which is how a field is cleared.
     *
     * @param  array<string, mixed>  $validated
     */
    public static function toUpdateData(array $validated, int $id, ?int $userId, bool $isDefault): UpdateExerciseData
    {
        $provided = array_values(array_filter(
            UpdateExerciseData::PARTIAL_COLUMNS,
            static fn (string $column): bool => array_key_exists($column, $validated),
        ));

        return new UpdateExerciseData(
            id: $id,
            name: trim((string) ($validated['name'] ?? '')),
            desc: self::trimmedOrNull(self::stringOrNull($validated, 'desc')),
            instructions: self::trimmedOrNull(self::stringOrNull($validated, 'instructions')),
            targetMuscle: self::choiceOrNull(self::stringOrNull($validated, 'target_munscle')),
            bodyArea: self::choiceOrNull(self::stringOrNull($validated, 'body_area')),
            difficultyLevel: self::choiceOrNull(self::stringOrNull($validated, 'difficulety_klevel')),
            equipmentNeeded: self::trimmedOrNull(self::stringOrNull($validated, 'equipment_needed')),
            userId: $userId,
            isActive: (bool) ($validated['is_active'] ?? true),
            isDefault: $isDefault,
            videoUrl: self::trimmedOrNull(self::stringOrNull($validated, 'video_url')),
            provided: $provided,
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private static function stringOrNull(array $validated, string $key): ?string
    {
        if (! array_key_exists($key, $validated) || $validated[$key] === null) {
            return null;
        }

        return is_string($validated[$key]) ? $validated[$key] : (string) $validated[$key];
    }

    private static function booleanFrom(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
