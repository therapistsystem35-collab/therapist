<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\SharedExercisePage;
use App\Domains\Exercises\Interface\Services\IExerciseShareService;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Support\ExerciseInstructionSteps;

/**
 * The public play page of a shared exercise: name, picture and steps only.
 */
final class ShowSharedExerciseAction
{
    public function __construct(
        private readonly IExerciseShareService $shareService,
    ) {}

    /** Null when the token is unknown or revoked. */
    public function execute(string $token): ?SharedExercisePage
    {
        $exercise = $this->shareService->findShared($token)?->exercise;

        if ($exercise === null) {
            return null;
        }

        $document = $exercise->coverImageDocument;

        return new SharedExercisePage(
            name: trim((string) $exercise->name),
            steps: ExerciseInstructionSteps::split($exercise->instructions),
            hasMedia: $document instanceof ExerciseDocument && $document->isImage(),
        );
    }
}
