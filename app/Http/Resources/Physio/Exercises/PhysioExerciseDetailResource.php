<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Exercises;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseInstructionSteps;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Http\Resources\Exercises\ExerciseCardResource;
use App\Http\Resources\Exercises\ExerciseDocumentResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The physio exercise details page and edit form: the card, labels, steps, attachments, the stored
 * off-catalog choices (`legacy`), the pickers (`catalog`) and the `edit` field values (the 422 keys).
 *
 * @property Exercise $resource
 */
final class PhysioExerciseDetailResource extends JsonResource
{
    public function __construct(Exercise $exercise, private readonly int $therapistUserId)
    {
        parent::__construct($exercise);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $row = ExerciseLibraryRowPresenter::toPhysioDetailsArray($this->resource, $this->therapistUserId);
        $legacy = ExerciseFormRules::offCatalogChoices($this->resource->only(ExerciseFormRules::CHOICE_COLUMNS));
        $label = static fn (mixed $value, callable $labelOf): ?string => is_string($value) && $value !== '' ? $labelOf($value) : null;

        return [
            ...ExerciseCardResource::card($row),
            'desc' => (string) ($row['desc'] ?? ''),
            'instructions' => (string) ($row['instructions'] ?? ''),
            'video_url' => (string) ($row['video_url'] ?? ''),
            'body_area_label' => $label($row['body_area'] ?? null, ExerciseBodyAreas::label(...)),
            'difficulty_label' => $label($row['difficulety_klevel'] ?? null, ExerciseDifficultyLevels::label(...)),
            'target_muscle_label' => $label($row['target_munscle'] ?? null, ExerciseTargetMuscles::label(...)),
            'instruction_steps' => ExerciseInstructionSteps::split((string) ($row['instructions'] ?? '')),
            'documents' => ExerciseDocumentResource::collection($this->resource->documents)->resolve($request),
            'legacy' => $legacy,
            'catalog' => self::catalog($legacy),
            'edit' => self::edit($row),
        ];
    }

    /**
     * The choice pickers of the physio exercise form and library filters.
     *
     * @param  array<string, string>  $legacy
     * @return array<string, mixed>
     */
    public static function catalog(array $legacy = []): array
    {
        return [
            'body_areas' => ExerciseBodyAreas::options(),
            'target_muscles' => ExerciseTargetMuscles::options(),
            'difficulties' => ExerciseDifficultyLevels::options(),
            'legacy' => $legacy,
            'not_specified' => ExerciseFormRules::NOT_SPECIFIED,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function edit(array $row): array
    {
        $choice = static function (mixed $value): string {
            $text = trim((string) ($value ?? ''));

            return $text === '' ? ExerciseFormRules::NOT_SPECIFIED : $text;
        };

        return [
            'name' => (string) ($row['name'] ?? ''),
            'desc' => (string) ($row['desc'] ?? ''),
            'instructions' => (string) ($row['instructions'] ?? ''),
            'video_url' => (string) ($row['video_url'] ?? ''),
            'target_munscle' => $choice($row['target_munscle'] ?? null),
            'body_area' => $choice($row['body_area'] ?? null),
            'difficulety_klevel' => $choice($row['difficulety_klevel'] ?? null),
            'equipment_needed' => (string) ($row['equipment_needed'] ?? ''),
            'is_active' => (bool) ($row['is_active'] ?? true),
        ];
    }
}
