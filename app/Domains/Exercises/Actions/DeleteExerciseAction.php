<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\DeleteExerciseData;
use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\System_Loggings\Services\AuditLogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class DeleteExerciseAction
{
    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
        private readonly AuditLogService $auditLogService,
        private readonly DeleteExerciseDocumentFileAction $deleteDocumentFileAction,
        private readonly ExerciseDocumentService $exerciseDocumentService,
    ) {}

    public function execute(DeleteExerciseData $data): void
    {
        $exercise = $this->exerciseRepository->findById($data->id);

        if ($exercise === null) {
            throw new ModelNotFoundException('Exercise not found.');
        }

        if ($this->exerciseRepository->isReferencedBySessionExercise($data->id)) {
            throw ExerciseCannotBeDeleted::sessionExercisesStillLinked();
        }

        $actorId = auth()->id() !== null ? (int) auth()->id() : null;
        foreach ($this->exerciseDocumentService->listForExercise($data->id) as $document) {
            $this->deleteDocumentFileAction->execute(new DeleteExerciseDocumentData(
                documentId: (int) $document->id,
                deletedBy: $actorId,
            ));
        }

        $this->exerciseRepository->delete($exercise);

        $this->auditLogService->log(
            'exercise.deleted',
            $exercise,
            $actorId,
            [],
            ['exercise_id' => $data->id],
        );
    }
}
