<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

use App\Domains\Exercises\Enums\ExerciseApiPanel;

/**
 * Panel-scoped exercise library list request for JSON (and SSR seed) consumers.
 */
final readonly class ListExerciseLibraryData
{
    public function __construct(
        public ExerciseApiPanel $panel,
        public ExerciseLibraryQueryData $query,
        public ?int $therapistUserId = null,
        public bool $includeStats = true,
    ) {}
}
