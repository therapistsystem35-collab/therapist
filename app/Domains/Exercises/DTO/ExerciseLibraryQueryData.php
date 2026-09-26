<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

use App\Domains\Exercises\Support\ExerciseApiRequest;

/**
 * Query parameters for paginated exercise library lists (Admin / Physio / JSON).
 */
final readonly class ExerciseLibraryQueryData
{
    public const int DEFAULT_PER_PAGE = 48;

    /**
     * Physio Status filter baseline: active only. Admin keeps 'all'.
     */
    public const string PHYSIO_DEFAULT_ACTIVE_STATUS = 'active';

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

    /**
     * Physio library filters from query-string style input (JSON endpoint and
     * Livewire bulk actions share this so counts and lists use one filter set).
     *
     * @param  array<string, mixed>  $input
     */
    public static function fromPhysioInput(array $input, int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): self
    {
        return new self(
            page: max(1, $page),
            perPage: max(1, min(100, $perPage)),
            search: trim((string) ($input['q'] ?? '')),
            bodyArea: trim((string) ($input['body_area'] ?? '')),
            targetMuscle: trim((string) ($input['target_muscle'] ?? '')),
            difficulty: trim((string) ($input['difficulty'] ?? '')),
            sort: ExerciseApiRequest::normalizeChoice(
                (string) ($input['sort'] ?? 'name'),
                ['name', 'difficulty', 'recent'],
            ),
            librarySource: ExerciseApiRequest::normalizeChoice(
                (string) ($input['library_source'] ?? 'all'),
                ['all', 'default', 'mine'],
            ),
            activeStatus: ExerciseApiRequest::normalizeChoice(
                (string) ($input['active_status'] ?? self::PHYSIO_DEFAULT_ACTIVE_STATUS),
                // First entry is the fallback for unknown values.
                [self::PHYSIO_DEFAULT_ACTIVE_STATUS, 'all', 'inactive'],
            ),
        );
    }

    /**
     * @param  string  $baselineActiveStatus  The panel's default Status value, which does not count as a filter.
     */
    public function hasListFilters(string $baselineActiveStatus = 'all'): bool
    {
        return trim($this->search) !== ''
            || trim($this->bodyArea) !== ''
            || trim($this->targetMuscle) !== ''
            || trim($this->difficulty) !== ''
            || $this->sort !== 'name'
            || $this->librarySource !== 'all'
            || $this->activeStatus !== $baselineActiveStatus
            || $this->defaultFilter !== 'all';
    }
}
