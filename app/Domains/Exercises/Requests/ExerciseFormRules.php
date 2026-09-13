<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Requests;

use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use Illuminate\Validation\Rule;

/**
 * Livewire validation bags for exercise create/update forms.
 *
 * Admin and Physio variants preserve panel-specific product rules
 * (optional difficulty / is_default / loose body_area vs required difficulty + enums).
 */
final class ExerciseFormRules
{
    public const NAME_MAX = 255;

    public const DESC_MAX = 5000;

    public const INSTRUCTIONS_MAX = 65000;

    public const TARGET_MUSCLE_MAX = 255;

    public const BODY_AREA_MAX = 255;

    public const DIFFICULTY_MAX = 255;

    public const EQUIPMENT_MAX = 255;

    public const VIDEO_URL_MAX = 2048;

    public const NOT_SPECIFIED = 'Not specified';

    /**
     * Admin library / details payload rules (flat keys, no Livewire prefix).
     *
     * @return array<string, list<mixed>>
     */
    public static function adminPayloadRules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:'.self::NAME_MAX],
            'desc' => ['nullable', 'string', 'max:'.self::DESC_MAX],
            'instructions' => ['nullable', 'string', 'max:'.self::INSTRUCTIONS_MAX],
            'video_url' => ['nullable', 'url', 'max:'.self::VIDEO_URL_MAX],
            'target_munscle' => ['nullable', 'string', 'max:'.self::TARGET_MUSCLE_MAX, Rule::in(ExerciseTargetMuscles::physioValidationValues())],
            'body_area' => ['nullable', 'string', 'max:'.self::BODY_AREA_MAX],
            'difficulety_klevel' => ['nullable', 'string', 'max:'.self::DIFFICULTY_MAX, Rule::in(ExerciseDifficultyLevels::physioValidationValues())],
            'equipment_needed' => ['nullable', 'string', 'max:'.self::EQUIPMENT_MAX],
            'is_active' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
        ];
    }

    /**
     * Physio library / details / session-create payload rules (flat keys).
     *
     * @return array<string, list<mixed>>
     */
    public static function physioPayloadRules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:'.self::NAME_MAX],
            'desc' => ['nullable', 'string', 'max:'.self::DESC_MAX],
            'instructions' => ['nullable', 'string', 'max:'.self::INSTRUCTIONS_MAX],
            'video_url' => ['nullable', 'url', 'max:'.self::VIDEO_URL_MAX],
            'target_munscle' => ['nullable', 'string', Rule::in(ExerciseTargetMuscles::physioValidationValues())],
            'body_area' => ['nullable', 'string', Rule::in(ExerciseBodyAreas::physioValidationValues())],
            'difficulety_klevel' => ['required', 'string', Rule::in(ExerciseDifficultyLevels::physioValidationValues())],
            'equipment_needed' => ['nullable', 'string', 'max:'.self::EQUIPMENT_MAX],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * Prefix flat rules for Livewire nested state (e.g. createData.name).
     *
     * @param  array<string, list<mixed>>  $rules
     * @return array<string, list<mixed>>
     */
    public static function withPrefix(array $rules, string $prefix): array
    {
        $prefixed = [];

        foreach ($rules as $field => $fieldRules) {
            $prefixed[$prefix.'.'.$field] = $fieldRules;
        }

        return $prefixed;
    }

    /**
     * HTML5 / Blade form limits shared by admin (and physio) exercise forms.
     *
     * @return array{
     *     nameMax: int,
     *     descMax: int,
     *     instructionsMax: int,
     *     targetMuscleMax: int,
     *     bodyAreaMax: int,
     *     difficultyMax: int,
     *     equipmentMax: int,
     *     videoUrlMax: int,
     *     notSpecified: string,
     * }
     */
    public static function limitsForView(): array
    {
        return [
            'nameMax' => self::NAME_MAX,
            'descMax' => self::DESC_MAX,
            'instructionsMax' => self::INSTRUCTIONS_MAX,
            'targetMuscleMax' => self::TARGET_MUSCLE_MAX,
            'bodyAreaMax' => self::BODY_AREA_MAX,
            'difficultyMax' => self::DIFFICULTY_MAX,
            'equipmentMax' => self::EQUIPMENT_MAX,
            'videoUrlMax' => self::VIDEO_URL_MAX,
            'notSpecified' => self::NOT_SPECIFIED,
        ];
    }
}
