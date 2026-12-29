<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Exercises;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\AdminExerciseCreater;
use App\Domains\Exercises\Support\ExerciseInstructionSteps;
use App\Http\Data\Shared\Exercises\ExerciseDocumentData;
use App\Http\Data\Shared\Exercises\ExerciseLabels;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/exercises/{exercise}: the admin exercise page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminExerciseDetailData extends Data
{
    private const string STAMP_FORMAT = 'M j, Y · H:i';

    /**
     * @param  list<string>  $instructionSteps
     * @param  list<ExerciseDocumentData>  $documents
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $videoUrl,
        public string $targetMunscle,
        public string $bodyArea,
        public string $difficuletyKlevel,
        public string $equipmentNeeded,
        public bool $isActive,
        public bool $isDefault,
        public int $imagesCount,
        public int $documentsCount,
        public ?string $coverUrl,
        public bool $canDelete,
        public ?string $createrOwnerLabel,
        public ?string $bodyAreaLabel,
        public ?string $difficultyLabel,
        public ?string $targetMuscleLabel,
        public int $exerciseNumber,
        public string $desc,
        public string $instructions,
        public array $instructionSteps,
        /** ISO 8601 */
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $createdAtLabel,
        public ?string $updatedAtLabel,
        public ?string $ownerLabel,
        public array $documents,
        public AdminExerciseEditData $edit,
        public AdminExerciseOptionsData $options,
    ) {}

    /**
     * @param  list<array{user_id: int, label: string}>  $therapists
     */
    public static function forExercise(Exercise $exercise, array $therapists, ?int $authId): self
    {
        $row = ExerciseLibraryRowPresenter::toAdminDetailsArray($exercise);
        $creater = AdminExerciseCreater::classify(
            isset($row['user_id']) ? (int) $row['user_id'] : null,
            $authId,
            array_map(static fn (array $option): int => (int) $option['user_id'], $therapists),
            (bool) ($row['is_default'] ?? false),
        );
        $placeholder = static function (mixed $value): string {
            $text = trim((string) ($value ?? ''));

            return $text !== '' ? $text : ExerciseFormRules::NOT_SPECIFIED;
        };

        return new self(
            id: EncryptedId::encode((int) $row['id']),
            name: (string) $row['name'],
            videoUrl: (string) $row['video_url'],
            targetMunscle: (string) $row['target_munscle'],
            bodyArea: (string) $row['body_area'],
            difficuletyKlevel: (string) $row['difficulety_klevel'],
            equipmentNeeded: (string) $row['equipment_needed'],
            isActive: (bool) $row['is_active'],
            isDefault: (bool) $row['is_default'],
            imagesCount: (int) $row['images_count'],
            documentsCount: (int) $row['documents_count'],
            coverUrl: $row['cover_url'],
            canDelete: (bool) $row['can_delete'],
            createrOwnerLabel: $row['creater_owner_label'],
            bodyAreaLabel: ExerciseLabels::bodyArea($row),
            difficultyLabel: ExerciseLabels::difficulty($row),
            targetMuscleLabel: ExerciseLabels::targetMuscle($row),
            exerciseNumber: (int) $exercise->getKey(),
            desc: (string) ($row['desc'] ?? ''),
            instructions: (string) ($row['instructions'] ?? ''),
            instructionSteps: ExerciseInstructionSteps::split((string) ($row['instructions'] ?? '')),
            createdAt: $row['created_at'] ?? null,
            updatedAt: $row['updated_at'] ?? null,
            createdAtLabel: $exercise->created_at?->format(self::STAMP_FORMAT),
            updatedAtLabel: $exercise->updated_at?->format(self::STAMP_FORMAT),
            ownerLabel: $row['creater_owner_label'],
            documents: $exercise->documents->map(static fn (ExerciseDocument $document): ExerciseDocumentData => ExerciseDocumentData::forDocument($document))->values()->all(),
            edit: new AdminExerciseEditData(
                name: (string) ($row['name'] ?? ''),
                desc: (string) ($row['desc'] ?? ''),
                instructions: (string) ($row['instructions'] ?? ''),
                videoUrl: (string) ($row['video_url'] ?? ''),
                targetMunscle: $placeholder($row['target_munscle'] ?? null),
                bodyArea: $placeholder($row['body_area'] ?? null),
                difficuletyKlevel: $placeholder($row['difficulety_klevel'] ?? null),
                equipmentNeeded: (string) ($row['equipment_needed'] ?? ''),
                createrType: $creater['type'],
                createrTherapistId: $creater['therapist_user_id'] !== null ? EncryptedId::encode($creater['therapist_user_id']) : '',
                createrOtherLabel: $creater['type'] === 'other' ? (string) ($row['creater_owner_label'] ?? '') : '',
                isActive: (bool) ($row['is_active'] ?? true),
                isDefault: $creater['is_default'],
            ),
            options: AdminExerciseOptionsData::forTherapists($therapists, [
                'body_area' => $row['body_area'] ?? null,
                'difficulety_klevel' => $row['difficulety_klevel'] ?? null,
                'target_munscle' => $row['target_munscle'] ?? null,
            ]),
        );
    }
}
