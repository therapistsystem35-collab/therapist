<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Exercises;

use App\Core\Support\EncryptedId;
use App\Http\Data\Shared\Exercises\ExerciseLabels;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An exercise in the admin library (ExerciseLibraryRowPresenter::toAdminLibraryArray). */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminExerciseCardData extends Data
{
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
        /** "Name · email" of the therapist who made it; null for the admin library. */
        public ?string $createrOwnerLabel,
        public ?string $bodyAreaLabel,
        public ?string $difficultyLabel,
        public ?string $targetMuscleLabel,
    ) {}

    /** @param  array<string, mixed>  $row */
    public static function forRow(array $row): self
    {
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
        );
    }
}
