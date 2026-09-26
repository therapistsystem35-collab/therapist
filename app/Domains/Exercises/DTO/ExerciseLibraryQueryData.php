<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

/**
 * Query parameters for paginated exercise library lists (Admin / Physio / JSON).
 */
final readonly class ExerciseLibraryQueryData
{
    public const int DEFAULT_PER_PAGE = 48;

    public function __construct(
        public int $page = 1,
        public int $perPage = self::DEFAULT_PER_PAGE,
        public string $search = '',
        public string $bodyArea = '',
        public string $targetMuscle = '',
        public string $difficulty = '',
        public string $sort = 'name',
        public string $librarySource = 'all',
        public string $activeStatus = 'all',
        public string $defaultFilter = 'all',
    ) {}

    public function hasListFilters(): bool
    {
        return trim($this->search) !== ''
            || trim($this->bodyArea) !== ''
            || trim($this->targetMuscle) !== ''
            || trim($this->difficulty) !== ''
            || $this->sort !== 'name'
            || $this->librarySource !== 'all'
            || $this->activeStatus !== 'all'
            || $this->defaultFilter !== 'all';
    }
}
