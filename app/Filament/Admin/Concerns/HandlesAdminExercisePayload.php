<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

/**
 * Shared rules, limits and payload normalization for the admin exercise forms.
 *
 * Lives in the UI (Filament) layer because it is pure presentation-side
 * preparation: it does not own domain logic — domain rules stay in
 * {@see \App\Domains\Exercises\Actions\CreateExerciseAction} and
 * {@see \App\Domains\Exercises\Actions\UpdateExerciseAction}.
 */
trait HandlesAdminExercisePayload
{
    /**
     * Realistic limits kept in sync with the frontend Alpine validator
     * ({@see public/js/filament/admin/admin-exercises.js LIMITS}).
     */
    private const ADMIN_EXERCISE_NAME_MAX = 120;

    private const ADMIN_EXERCISE_DESC_MAX = 1000;

    private const ADMIN_EXERCISE_INSTRUCTIONS_MAX = 4000;

    private const ADMIN_EXERCISE_TARGET_MUSCLE_MAX = 255;

    private const ADMIN_EXERCISE_BODY_AREA_MAX = 255;

    private const ADMIN_EXERCISE_DIFFICULTY_MAX = 255;

    private const ADMIN_EXERCISE_EQUIPMENT_MAX = 150;

    private const ADMIN_EXERCISE_NOT_SPECIFIED = 'Not specified';

    /**
     * @return array<string, mixed>
     */
    protected function adminExercisePayloadRules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:'.self::ADMIN_EXERCISE_NAME_MAX],
            'desc' => ['nullable', 'string', 'max:'.self::ADMIN_EXERCISE_DESC_MAX],
            'instructions' => ['nullable', 'string', 'max:'.self::ADMIN_EXERCISE_INSTRUCTIONS_MAX],
            'target_munscle' => ['nullable', 'string', 'max:'.self::ADMIN_EXERCISE_TARGET_MUSCLE_MAX],
            'body_area' => ['nullable', 'string', 'max:'.self::ADMIN_EXERCISE_BODY_AREA_MAX],
            'difficulety_klevel' => ['nullable', 'string', 'max:'.self::ADMIN_EXERCISE_DIFFICULTY_MAX],
            'equipment_needed' => ['nullable', 'string', 'max:'.self::ADMIN_EXERCISE_EQUIPMENT_MAX],
            'is_active' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
        ];
    }

    /**
     * Trim strings, map empty / "Not specified" to null, normalize booleans.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function prepareAdminExercisePayload(array $payload): array
    {
        if (isset($payload['name']) && is_string($payload['name'])) {
            $payload['name'] = trim($payload['name']);
        }

        foreach (['desc', 'instructions', 'target_munscle', 'body_area', 'difficulety_klevel', 'equipment_needed'] as $key) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }
            if (! is_string($payload[$key])) {
                continue;
            }
            $trimmed = trim($payload[$key]);
            if ($trimmed === '' || $trimmed === self::ADMIN_EXERCISE_NOT_SPECIFIED) {
                $payload[$key] = null;
            }
        }

        $payload['is_active'] = $this->booleanFromAdminPayload($payload['is_active'] ?? true);
        $payload['is_default'] = $this->booleanFromAdminPayload($payload['is_default'] ?? true);

        return $payload;
    }

    protected function booleanFromAdminPayload(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    protected function trimmedOrNullAdminPayload(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array{
     *     nameMax: int,
     *     descMax: int,
     *     instructionsMax: int,
     *     targetMuscleMax: int,
     *     bodyAreaMax: int,
     *     difficultyMax: int,
     *     equipmentMax: int,
     *     notSpecified: string,
     * }
     */
    protected function adminExerciseFormLimitsForView(): array
    {
        return [
            'nameMax' => self::ADMIN_EXERCISE_NAME_MAX,
            'descMax' => self::ADMIN_EXERCISE_DESC_MAX,
            'instructionsMax' => self::ADMIN_EXERCISE_INSTRUCTIONS_MAX,
            'targetMuscleMax' => self::ADMIN_EXERCISE_TARGET_MUSCLE_MAX,
            'bodyAreaMax' => self::ADMIN_EXERCISE_BODY_AREA_MAX,
            'difficultyMax' => self::ADMIN_EXERCISE_DIFFICULTY_MAX,
            'equipmentMax' => self::ADMIN_EXERCISE_EQUIPMENT_MAX,
            'notSpecified' => self::ADMIN_EXERCISE_NOT_SPECIFIED,
        ];
    }
}
