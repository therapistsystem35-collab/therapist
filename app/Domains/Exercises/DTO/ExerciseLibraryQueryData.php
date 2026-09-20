<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

/**
 * Query parameters for paginated exercise library lists (Admin / Physio / JSON).
 */
final readonly class ExerciseLibraryQueryData
{
    public const int DEFAULT_PER_PAGE = 36;

    public function __construct(
        public int $page = 1,
        public int $perPage = self::DEFAULT_PER_PAGE,
        public string $search = '',
        public string $bodyArea = '',
        public string $difficulty = '',
        public string $librarySource = 'all',
        public string $activeStatus = 'all',
        public string $defaultFilter = 'all',
    ) {}

    public function hasListFilters(): bool
    {
        return trim($this->search) !== ''
            || trim($this->bodyArea) !== ''
            || trim($this->difficulty) !== ''
            || $this->librarySource !== 'all'
            || $this->activeStatus !== 'all'
            || $this->defaultFilter !== 'all';
    }
}
