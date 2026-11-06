<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\SetDefaultLibraryModeData;
use App\Domains\Exercises\Services\ExerciseVisibilityService;

final class SetDefaultLibraryModeAction
{
    public function __construct(
        private readonly ExerciseVisibilityService $visibilityService,
    ) {}

    /**
     * @return bool Whether the mode changed.
     */
    public function execute(SetDefaultLibraryModeData $data): bool
    {
        return $this->visibilityService->setDefaultLibraryMode($data);
    }
}
