<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Exercises;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An exercise in the physio library (ExerciseLibraryRowPresenter::toPhysioLibraryArray). */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioExerciseCardData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $videoUrl,
        public string $targetMunscle,
        public string $bodyArea,
        public string $difficuletyKlevel,
        public string $equipmentNeeded,
        public bool $isDefault,
        /** For a default exercise: whether this therapist shows it. */
        public bool $isActive,
        public bool $isOwn,
        public bool $canToggleActive,
        public bool $canEdit,
        public bool $canPin,
        public bool $isPinned,
        public bool $canDelete,
        /** default_library or inactive */
        public ?string $libraryLabel,
        public ?string $libraryLabelText,
        public ?string $coverUrl,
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
        );
    }
}
