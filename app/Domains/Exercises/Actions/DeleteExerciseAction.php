<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class DeleteExerciseAction
{
    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
        private readonly AuditLogService $auditLogService,
        private readonly DeleteExerciseDocumentFileAction $deleteDocumentFileAction,
        private readonly ExerciseDocumentService $exerciseDocumentService,
    ) {}

    public function execute(int $id): void
    {
        $exercise = $this->exerciseRepository->findById($id);

        if ($exercise === null) {
            throw new ModelNotFoundException('Exercise not found.');
        }

        if ($this->exerciseRepository->isReferencedBySessionExercise($id)) {
            throw ExerciseCannotBeDeleted::sessionExercisesStillLinked();
        }

        $actorId = auth()->id() !== null ? (int) auth()->id() : null;
        foreach ($this->exerciseDocumentService->listForExercise($id) as $document) {
            $this->deleteDocumentFileAction->execute(new DeleteExerciseDocumentData(
                documentId: (int) $document->id,
                deletedBy: $actorId,
            ));
        }

        $this->exerciseRepository->delete($exercise);

        $this->auditLogService->log(
            AuditAction::ExerciseDeleted,
            $exercise,
            $actorId,
            [],
            ['exercise_id' => $id],
        );

        AdminExerciseLibraryStatsCache::forgetUnlessImportBusy();
    }
}
