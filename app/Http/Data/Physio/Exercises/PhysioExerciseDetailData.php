<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Exercises;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\ExerciseInstructionSteps;
use App\Http\Data\Shared\Exercises\ExerciseDocumentData;
use App\Http\Data\Shared\Exercises\ExerciseLabels;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/exercises/{exercise}: the physio exercise page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioExerciseDetailData extends Data
{
    /**
     * @param  list<string>  $instructionSteps
     * @param  list<ExerciseDocumentData>  $documents
     * @param  array<string, string>  $legacy  off-catalog values, by column
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $videoUrl,
        public string $targetMunscle,
        public string $bodyArea,
        public string $difficuletyKlevel,
        public string $equipmentNeeded,
        public bool $isDefault,
        public bool $isActive,
        public bool $isOwn,
        public bool $canToggleActive,
        public bool $canEdit,
        public bool $canPin,
        public bool $isPinned,
        public bool $canDelete,
        public ?string $libraryLabel,
        public ?string $libraryLabelText,
        public ?string $coverUrl,
        public string $desc,
        public string $instructions,
        public ?string $bodyAreaLabel,
        public ?string $difficultyLabel,
        public ?string $targetMuscleLabel,
        public array $instructionSteps,
        public array $documents,
        public array $legacy,
        public ExerciseCatalogData $catalog,
        public PhysioExerciseEditData $edit,
    ) {}

    public static function forExercise(Exercise $exercise, int $therapistUserId): self
    {
        $row = ExerciseLibraryRowPresenter::toPhysioDetailsArray($exercise, $therapistUserId);
        $legacy = ExerciseFormRules::offCatalogChoices($exercise->only(ExerciseFormRules::CHOICE_COLUMNS));
        $choice = static function (mixed $value): string {
            $text = trim((string) ($value ?? ''));

            return $text === '' ? ExerciseFormRules::NOT_SPECIFIED : $text;
        };

        return new self(
            id: EncryptedId::encode((int) $row['id']),
            name: (string) $row['name'],
            videoUrl: (string) ($row['video_url'] ?? ''),
            targetMunscle: (string) $row['target_munscle'],
            bodyArea: (string) $row['body_area'],
            difficuletyKlevel: (string) $row['difficulety_klevel'],
            equipmentNeeded: (string) $row['equipment_needed'],
            isDefault: (bool) $row['is_default'],
            isActive: (bool) $row['is_active'],
            isOwn: (bool) $row['is_own'],
            canToggleActive: (bool) $row['can_toggle_active'],
            canEdit: (bool) $row['can_edit'],
            canPin: (bool) $row['can_pin'],
            isPinned: (bool) $row['is_pinned'],
            canDelete: (bool) $row['can_delete'],
            libraryLabel: $row['library_label'],
            libraryLabelText: $row['library_label_text'],
            coverUrl: $row['cover_url'],
            desc: (string) ($row['desc'] ?? ''),
            instructions: (string) ($row['instructions'] ?? ''),
            bodyAreaLabel: ExerciseLabels::bodyArea($row),
            difficultyLabel: ExerciseLabels::difficulty($row),
            targetMuscleLabel: ExerciseLabels::targetMuscle($row),
            instructionSteps: ExerciseInstructionSteps::split((string) ($row['instructions'] ?? '')),
            documents: $exercise->documents->map(static fn (ExerciseDocument $document): ExerciseDocumentData => ExerciseDocumentData::forDocument($document))->values()->all(),
            legacy: $legacy,
            catalog: ExerciseCatalogData::build($legacy),
            edit: new PhysioExerciseEditData(
                name: (string) ($row['name'] ?? ''),
                desc: (string) ($row['desc'] ?? ''),
                instructions: (string) ($row['instructions'] ?? ''),
                videoUrl: (string) ($row['video_url'] ?? ''),
                targetMunscle: $choice($row['target_munscle'] ?? null),
                bodyArea: $choice($row['body_area'] ?? null),
                difficuletyKlevel: $choice($row['difficulety_klevel'] ?? null),
                equipmentNeeded: (string) ($row['equipment_needed'] ?? ''),
                isActive: (bool) ($row['is_active'] ?? true),
            ),
        );
    }
}
