<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Exercises;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\AdminExerciseCreater;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseInstructionSteps;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Http\Resources\Exercises\ExerciseCardResource;
use App\Http\Resources\Exercises\ExerciseDocumentResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The admin exercise details page and edit form: the card, long text, attachments, the `edit` field
 * values (the 422 keys of the form) and the form `options`.
 *
 * @property Exercise $resource
 */
final class AdminExerciseDetailResource extends JsonResource
{
    /** The audit date format of the Filament page. */
    private const STAMP_FORMAT = 'M j, Y · H:i';

    /**
     * The human labels of the three classification values, null when unset (like the physio detail's `*_label`).
     *
     * @param  array<string, mixed>  $row
     * @return array{body_area_label: string|null, difficulty_label: string|null, target_muscle_label: string|null}
     */
    public static function labels(array $row): array
    {
        $label = static fn (mixed $value, callable $labelOf): ?string => is_string($value) && trim($value) !== '' ? $labelOf($value) : null;

        return [
            'body_area_label' => $label($row['body_area'] ?? null, ExerciseBodyAreas::label(...)),
            'difficulty_label' => $label($row['difficulety_klevel'] ?? null, ExerciseDifficultyLevels::label(...)),
            'target_muscle_label' => $label($row['target_munscle'] ?? null, ExerciseTargetMuscles::label(...)),
        ];
    }

    /**
     * The list filters as `{value, label}` pairs: the stored values stay the filter values.
     *
     * @param  array<string, mixed>  $options  ListExerciseLibraryAction `filterOptions`
     * @return array<string, mixed>
     */
    public static function labelledFilterOptions(array $options): array
    {
        $pairs = static fn (array $values, callable $labelOf): array => array_map(
            static fn (string $value): array => ['value' => $value, 'label' => $labelOf($value)],
            array_values($values),
        );

        return [
            ...$options,
            'body_areas' => $pairs($options['body_areas'] ?? [], ExerciseBodyAreas::label(...)),
            'difficulties' => $pairs($options['difficulties'] ?? [], ExerciseDifficultyLevels::label(...)),
            'target_muscles' => $pairs($options['target_muscles'] ?? [], ExerciseTargetMuscles::label(...)),
        ];
    }

    /**
     * @param  list<array{user_id: int, label: string}>  $therapists  TherapistUserSelectRepository::allTherapistsForAdminSelectOrderedByLabel()
     */
    public function __construct(Exercise $exercise, private readonly array $therapists)
    {
        parent::__construct($exercise);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $row = ExerciseLibraryRowPresenter::toAdminDetailsArray($this->resource);

        return [
            ...ExerciseCardResource::card($row),
            ...self::labels($row),
            'exercise_number' => (int) $this->resource->getKey(),
            'desc' => (string) ($row['desc'] ?? ''),
            'instructions' => (string) ($row['instructions'] ?? ''),
            'instruction_steps' => ExerciseInstructionSteps::split((string) ($row['instructions'] ?? '')),
            'video_url' => (string) ($row['video_url'] ?? ''),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
            'created_at_label' => $this->resource->created_at?->format(self::STAMP_FORMAT),
            'updated_at_label' => $this->resource->updated_at?->format(self::STAMP_FORMAT),
            'owner_label' => $row['creater_owner_label'],
            'documents' => ExerciseDocumentResource::collection($this->resource->documents)->resolve($request),
            'edit' => $this->edit($row, $request->user()?->id !== null ? (int) $request->user()->id : null),
            'options' => (new AdminExerciseOptionsResource($this->therapists, [
                'body_area' => $row['body_area'] ?? null,
                'difficulety_klevel' => $row['difficulety_klevel'] ?? null,
                'target_munscle' => $row['target_munscle'] ?? null,
            ]))->resolve($request),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function edit(array $row, ?int $authId): array
    {
        $creater = AdminExerciseCreater::classify(
            isset($row['user_id']) ? (int) $row['user_id'] : null,
            $authId,
            array_map(static fn (array $option): int => (int) $option['user_id'], $this->therapists),
            (bool) ($row['is_default'] ?? false),
        );
        $type = $creater['type'];

        $placeholder = static function (mixed $value): string {
            $text = trim((string) ($value ?? ''));

            return $text !== '' ? $text : ExerciseFormRules::NOT_SPECIFIED;
        };

        return [
            'name' => (string) ($row['name'] ?? ''),
            'desc' => (string) ($row['desc'] ?? ''),
            'instructions' => (string) ($row['instructions'] ?? ''),
            'video_url' => (string) ($row['video_url'] ?? ''),
            'target_munscle' => $placeholder($row['target_munscle'] ?? null),
            'body_area' => $placeholder($row['body_area'] ?? null),
            'difficulety_klevel' => $placeholder($row['difficulety_klevel'] ?? null),
            'equipment_needed' => (string) ($row['equipment_needed'] ?? ''),
            'creater_type' => $type,
            'creater_therapist_id' => $creater['therapist_user_id'] !== null ? EncryptedId::encode($creater['therapist_user_id']) : '',
            'creater_other_label' => $type === 'other' ? (string) ($row['creater_owner_label'] ?? '') : '',
            'is_active' => (bool) ($row['is_active'] ?? true),
            'is_default' => $creater['is_default'],
        ];
    }
}
