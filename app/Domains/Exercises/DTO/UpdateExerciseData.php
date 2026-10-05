<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

readonly class UpdateExerciseData
{
    /**
     * Columns a caller may leave out of an update. Anything else on this DTO
     * (owner, default flag) is always written.
     *
     * @var list<string>
     */
    public const PARTIAL_COLUMNS = [
        'name',
        'desc',
        'instructions',
        'video_url',
        'target_munscle',
        'body_area',
        'difficulety_klevel',
        'equipment_needed',
        'is_active',
    ];

    /**
     * @param  list<string>|null  $provided  Column names the caller actually supplied.
     *                                        A column that is not listed is left unchanged;
     *                                        a listed column with a null value is cleared.
     *                                        null means every column was supplied.
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $desc,
        public ?string $instructions,
        public ?string $targetMuscle,
        public ?string $bodyArea,
        public ?string $difficultyLevel,
        public ?string $equipmentNeeded,
        public ?int $userId,
        public bool $isActive,
        public bool $isDefault,
        public ?string $videoUrl = null,
        public ?array $provided = null,
    ) {}

    public function provides(string $column): bool
    {
        return $this->provided === null || in_array($column, $this->provided, true);
    }
}
