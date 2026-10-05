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

    /** Catalog-backed columns on the exercise table. */
    public const CHOICE_COLUMNS = ['target_munscle', 'body_area', 'difficulety_klevel'];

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
     * @param  array<string, mixed>  $storedChoices  Values currently stored on the exercise being edited
     *                                                (target_munscle, body_area, difficulety_klevel). A stored
     *                                                value outside the catalog stays valid for that field so a
     *                                                save that leaves it alone does not fail or clear it. Any
     *                                                other off-catalog value is still rejected. Create passes none.
     * @return array<string, list<mixed>>
     */
    public static function physioPayloadRules(array $storedChoices = []): array
    {
        $legacy = self::offCatalogChoices($storedChoices);

        return [
            'name' => ['required', 'string', 'min:1', 'max:'.self::NAME_MAX],
            'desc' => ['nullable', 'string', 'max:'.self::DESC_MAX],
            'instructions' => ['nullable', 'string', 'max:'.self::INSTRUCTIONS_MAX],
            'video_url' => ['nullable', 'url', 'max:'.self::VIDEO_URL_MAX],
            'target_munscle' => ['nullable', 'string', Rule::in([...ExerciseTargetMuscles::physioValidationValues(), ...(isset($legacy['target_munscle']) ? [$legacy['target_munscle']] : [])])],
            'body_area' => ['nullable', 'string', Rule::in([...ExerciseBodyAreas::physioValidationValues(), ...(isset($legacy['body_area']) ? [$legacy['body_area']] : [])])],
            'difficulety_klevel' => ['required', 'string', Rule::in([...ExerciseDifficultyLevels::physioValidationValues(), ...(isset($legacy['difficulety_klevel']) ? [$legacy['difficulety_klevel']] : [])])],
            'equipment_needed' => ['nullable', 'string', 'max:'.self::EQUIPMENT_MAX],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * The stored choice values that are not in their catalog, keyed by column.
     * These are legacy or imported values; they are shown as an extra option in the edit
     * select and accepted unchanged, never rewritten.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, string>
     */
    public static function offCatalogChoices(array $stored): array
    {
        $catalogs = [
            'target_munscle' => ExerciseTargetMuscles::values(),
            'body_area' => ExerciseBodyAreas::values(),
            'difficulety_klevel' => ExerciseDifficultyLevels::values(),
        ];

        $off = [];

        foreach ($catalogs as $column => $values) {
            $value = $stored[$column] ?? null;

            if (! is_string($value) || trim($value) === '' || $value === self::NOT_SPECIFIED) {
                continue;
            }

            if (! in_array($value, $values, true)) {
                $off[$column] = $value;
            }
        }

        return $off;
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
     * Validation messages for the physio exercise fields under a Livewire prefix.
     *
     * @return array<string, string>
     */
    public static function physioMessages(string $prefix): array
    {
        return [
            "{$prefix}.name.required" => 'Exercise name is required.',
            "{$prefix}.name.max" => 'Exercise name must be at most 255 characters.',
            "{$prefix}.desc.max" => 'Description must be at most 5000 characters.',
            "{$prefix}.instructions.max" => 'Instructions are too long.',
            "{$prefix}.video_url.url" => 'Video URL must be a valid URL.',
            "{$prefix}.video_url.max" => 'Video URL must be at most 2048 characters.',
            "{$prefix}.target_munscle.in" => 'Invalid target muscle.',
            "{$prefix}.body_area.in" => 'Invalid body area.',
            "{$prefix}.difficulety_klevel.required" => 'Please choose a difficulty level.',
            "{$prefix}.difficulety_klevel.in" => 'Invalid difficulty level.',
            "{$prefix}.equipment_needed.max" => 'Equipment field must be at most 255 characters.',
            "{$prefix}.is_active.required" => 'Please choose exercise status.',
        ];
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
