<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\SetDefaultLibraryModeData;
use App\Domains\Exercises\Interface\Services\IExerciseVisibilityService;

final class SetDefaultLibraryModeAction
{
    public function __construct(
        private readonly IExerciseVisibilityService $visibilityService,
    ) {}

    /**
     * @return bool Whether the mode changed.
     */
    public function execute(SetDefaultLibraryModeData $data): bool
    {
        return $this->visibilityService->setDefaultLibraryMode($data);
    }
}
