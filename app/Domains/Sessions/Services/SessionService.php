<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Services;

use App\Core\Support\RequestMemo;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\DTO\UpdateSessionData;
use App\Domains\Sessions\Exceptions\InvalidSessionStateException;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Repositories\SessionRepository;
use App\Domains\Sessions\Support\SessionFieldGuard;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SessionService
{
    public function __construct(
        private readonly SessionRepository $sessionRepository,
        private readonly R2ObjectCleanupService $objectCleanupService,
    ) {}

    /**
     * @return Collection<int, WorkoutSession>
     */
    public function listForCase(int $injuryId): Collection
    {
        return $this->sessionRepository->listForCase($injuryId);
    }

    public function listFullDetailsForCase(int $injuryId, ?int $limit = null): Collection
    {
        return $this->sessionRepository->listFullDetailsForCase($injuryId, $limit);
    }

    public function findById(int $id): ?WorkoutSession
    {
        return RequestMemo::remember(
            "session.findById.{$id}",
            fn (): ?WorkoutSession => $this->sessionRepository->findById($id),
        );
    }

    public function findDaySessionsForPatient(
        int $therapistId,
        int $patientUserId,
        string $date,
    ): Collection {
        return $this->sessionRepository->findDaySessionsForPatient(
            $therapistId,
            $patientUserId,
            $date,
        );
    }

    public function findLastSessionForTherapistPatient(int $therapistId, int $patientUserId): ?WorkoutSession
    {
        return $this->sessionRepository->findLastSessionForTherapistPatient($therapistId, $patientUserId);
    }

    public function caseOrdinal(WorkoutSession $session): int
    {
        return $this->sessionRepository->caseOrdinal($session);
    }

    public function createForCase(CreateSessionData $data): WorkoutSession
    {
        $case = $this->resolveCase($data->injuryId);

        SessionFieldGuard::assertCaseAllowsNewSession($case);
        SessionFieldGuard::assertDateWithinCase($data->sessionDate, $case);
        SessionFieldGuard::assertDuration($data->durationMinutes);
        SessionFieldGuard::assertPainLevel($data->painLevelBefore, 'Pain level before');
        SessionFieldGuard::assertPainLevel($data->painLevelAfter, 'Pain level after');

        return $this->sessionRepository->createForCase([
            'injury_id' => $data->injuryId,
            'therapist_id' => $data->therapistId,
            'session_date' => $data->sessionDate,
            'duration_minutes' => $data->durationMinutes,
            'pain_level_before' => $data->painLevelBefore,
            'pain_level_after' => $data->painLevelAfter,
            'progression_evaluation' => $data->progressionEvaluation,
            'notes' => $data->notes,
            'feedback' => $data->feedback,
            'treatment' => $data->treatment,
        ]);
    }

    public function updateSession(
        WorkoutSession $session,
        UpdateSessionData $data
    ): WorkoutSession {
        $case = $this->resolveCase((int) $session->injury_id);

        SessionFieldGuard::assertCaseAllowsMutation($case, 'Cannot modify sessions on a closed case.');
        SessionFieldGuard::assertDateWithinCase($data->sessionDate, $case);
        SessionFieldGuard::assertDuration($data->durationMinutes);
        SessionFieldGuard::assertPainLevel($data->painLevelBefore, 'Pain level before');
        SessionFieldGuard::assertPainLevel($data->painLevelAfter, 'Pain level after');

        return $this->sessionRepository->updateSession($session, [
            'session_date' => $data->sessionDate,
            'duration_minutes' => $data->durationMinutes,
            'pain_level_before' => $data->painLevelBefore,
            'pain_level_after' => $data->painLevelAfter,
            'progression_evaluation' => $data->progressionEvaluation,
            'notes' => $data->notes,
            'feedback' => $data->feedback,
            'treatment' => $data->treatment,
        ]);
    }

    public function deleteSession(WorkoutSession $session): void
    {
        $case = $this->resolveCase((int) $session->injury_id);

        SessionFieldGuard::assertCaseAllowsMutation($case, 'Cannot delete sessions on a closed case.');

        $documents = $session->documents()->get(['id', 'file_url']);
        $pendingDeleteIds = [
            'session_documents' => $documents->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        ];

        // The objects are deleted only after the session row's delete commits (R2ObjectCleanupService
        // defers them), so a failed delete never leaves documents pointing at lost files.
        DB::transaction(function () use ($session, $documents, $pendingDeleteIds): void {
            $this->sessionRepository->deleteSession($session);

            foreach ($documents->unique('file_url') as $document) {
                $this->objectCleanupService->deleteIfUnreferenced(
                    storedPath: (string) $document->file_url,
                    pendingDeleteIds: $pendingDeleteIds,
                    sourceType: $session->getMorphClass(),
                    sourceId: (int) $session->id,
                    actorId: auth()->id() !== null ? (int) auth()->id() : null,
                );
            }
        });
    }

    private function resolveCase(int $injuryId): Injury
    {
        $case = Injury::query()->find($injuryId);

        if ($case === null) {
            throw new InvalidSessionStateException('Case not found for session.');
        }

        return $case;
    }
}
