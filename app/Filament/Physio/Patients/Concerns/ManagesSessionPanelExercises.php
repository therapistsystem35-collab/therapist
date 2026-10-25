<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Exercises\Actions\ExportExerciseProgramAction;
use App\Domains\Exercises\Exceptions\ExerciseProgramTooLargeException;
use App\Domains\Exports\Actions\RequestPhysioExportAction;
use App\Domains\Exports\DTO\RequestPhysioExportData;
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Exceptions\PhysioExportAlreadyInProgressException;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\Exceptions\InvalidSessionExerciseException;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Requests\SessionFormRules;
use App\Domains\Sessions\Services\SessionExerciseService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * Inline session-exercise table: pagination, edit row, remove confirm.
 * Add/create modals live in SessionExerciseLogModal (Phase 18 Slice C).
 */
trait ManagesSessionPanelExercises
{
    use GuardsAssignableExercise;
    use PicksSessionExercises;

    /**
     * #[Locked] — security identifier. Used by updateExercise() to look
     * up the row being edited; a tampered value could otherwise let a
     * therapist edit a session-exercise that does not belong to this
     * session. Set only via editExercise(int $id) after the
     * belongs-to-session guard succeeds.
     */
    #[Locked]
    public ?int $editingExerciseId = null;

    public ?int $exerciseEditForm_exercise_id = null;

    public ?int $exerciseEditForm_sets = null;

    public ?int $exerciseEditForm_reps = null;

    public ?float $exerciseEditForm_weight = null;

    public ?int $exerciseEditForm_duration_seconds = null;

    public ?int $exerciseEditForm_times_per_day = null;

    public ?int $exerciseEditForm_days_per_week = null;

    public ?string $exerciseEditForm_side = null;

    public ?string $exerciseEditForm_equipment = null;

    public ?string $exerciseEditForm_notes = null;

    /**
     * #[Locked] — same reasoning as $editingExerciseId. Set only via
     * confirmRemoveExercise(int $id) once the belongs-to-session guard
     * has run.
     */
    #[Locked]
    public ?int $deletingExerciseId = null;

    public int $exercisePage = 1;

    public int $exercisePerPage = 10;

    public string $exercisePickerSearch = '';

    /** @var list<int> */
    private const EXERCISE_PER_PAGE_OPTIONS = [10, 25, 50];

    #[On('session-exercises-changed')]
    public function refreshSessionExercises(): void
    {
        unset($this->exercises);
        $this->exercisePage = $this->exercisesLastPage;
    }

    /**
     * Queues this session's exercise program PDF (exports queue → R2 → notification).
     * Size gate runs on the request path; DomPDF runs in GeneratePhysioExportJob.
     */
    public function downloadExerciseProgram(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patient = $this->patient;
        abort_if($patient === null, 404);

        $this->authorizePatientOwnership($this->patientId);
        $this->authorizeCaseBelongsToPatient($this->caseId, (int) $patient->user_id);
        $this->authorizeSessionBelongsToCase($this->sessionId, $this->caseId);

        $exerciseCount = SessionExercise::query()
            ->where('session_id', $this->sessionId)
            ->count();

        if ($exerciseCount > ExportExerciseProgramAction::MAX_EXERCISES) {
            $this->notifyError(
                ExerciseProgramTooLargeException::overLimit(
                    $exerciseCount,
                    ExportExerciseProgramAction::MAX_EXERCISES,
                )->getMessage(),
            );

            return;
        }

        try {
            app(RequestPhysioExportAction::class)->execute(new RequestPhysioExportData(
                exportType: PhysioExportType::ExerciseProgramPdf,
                therapistId: $this->therapistUserId(),
                requestedBy: (int) auth()->id(),
                payload: [
                    'patient_id' => $this->patientId,
                    'case_id' => $this->caseId,
                    'session_id' => $this->sessionId,
                ],
            ));
        } catch (PhysioExportAlreadyInProgressException $exception) {
            $this->notifyWarning($exception->getMessage());

            return;
        }

        $this->notifySuccess('Exercise program PDF queued. You will be notified when it is ready to download.');
    }

    public function getExercisesProperty(): Collection
    {
        if ($this->sessionId <= 0) {
            return new Collection;
        }

        return app(SessionExerciseService::class)
            ->listForSession($this->sessionId);
    }

    /**
     * How many exercises in this session carry no sets, reps, weight, duration or frequency.
     * The Download PDF button warns before printing a program with such rows.
     */
    public function getExercisesWithoutDoseCountProperty(): int
    {
        return $this->exercises
            ->reject(static fn (SessionExercise $assignment): bool => ExportExerciseProgramAction::hasDose($assignment))
            ->count();
    }

    public function getExercisesTotalProperty(): int
    {
        return $this->exercises->count();
    }

    public function getExercisesLastPageProperty(): int
    {
        return max(1, (int) ceil($this->exercisesTotal / max(1, $this->exercisePerPage)));
    }

    public function getEffectiveExercisePageProperty(): int
    {
        return max(1, min($this->exercisePage, $this->exercisesLastPage));
    }

    public function getPaginatedExercisesProperty(): Collection
    {
        $offset = ($this->effectiveExercisePage - 1) * $this->exercisePerPage;

        return $this->exercises
            ->slice($offset, $this->exercisePerPage)
            ->values();
    }

    /**
     * @return list<int>
     */
    public function getExercisePerPageOptionsProperty(): array
    {
        return self::EXERCISE_PER_PAGE_OPTIONS;
    }

    public function updatedExercisePerPage(): void
    {
        if (! in_array($this->exercisePerPage, self::EXERCISE_PER_PAGE_OPTIONS, true)) {
            $this->exercisePerPage = self::EXERCISE_PER_PAGE_OPTIONS[0];
        }

        $this->exercisePage = 1;
    }

    public function gotoExercisePage(int $page): void
    {
        $this->exercisePage = max(1, min($page, $this->exercisesLastPage));
    }

    /**
     * Ownership guard for the inline exercise editor.
     *
     * The previous implementation set $editingExerciseId from a plain
     * wire:click and trusted it on the subsequent updateExercise()
     * call. A tampered Livewire payload could swap the id to a
     * SessionExercise belonging to a different session (and therefore
     * a different therapist). findOwnedSessionExercise() is the
     * authoritative belongs-to-session check; the #[Locked] attribute
     * on $editingExerciseId is the defence in depth that stops the
     * client from rewriting the id between this call and the next.
     */
    public function editExercise(int $exerciseId): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $exercise = $this->findOwnedSessionExercise($exerciseId);

        $this->gotoExercisePageFor($exerciseId);
        $this->editingExerciseId = $exerciseId;
        $this->exercisePickerSearch = '';
        $this->exerciseEditForm_exercise_id = $exercise->exercise_id;
        $this->exerciseEditForm_sets = $exercise->sets;
        $this->exerciseEditForm_reps = $exercise->reps;
        $this->exerciseEditForm_weight = $exercise->weight;
        $this->exerciseEditForm_duration_seconds = $exercise->duration_seconds;
        $this->exerciseEditForm_times_per_day = $exercise->times_per_day;
        $this->exerciseEditForm_days_per_week = $exercise->days_per_week;
        $this->exerciseEditForm_side = $exercise->side?->value;
        $this->exerciseEditForm_equipment = $exercise->eequipment;
        $this->exerciseEditForm_notes = $exercise->notes;
    }

    public function cancelEditExercise(): void
    {
        $this->editingExerciseId = null;
        $this->exercisePickerSearch = '';
    }

    public function updateExercise(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->editingExerciseId === null) {
            return;
        }

        $session = $this->ensureSession();
        $this->authorize('update', $session);

        $this->validate(
            SessionFormRules::exerciseFormRules('exerciseEditForm'),
            SessionFormRules::exerciseFormMessages('exerciseEditForm'),
        );

        $sessionExercise = $this->findOwnedSessionExercise((int) $this->editingExerciseId);

        // Swapping to a different library exercise is a new assignment; keeping
        // the same one must work even if it has since been deactivated.
        if ((int) $sessionExercise->exercise_id !== (int) $this->exerciseEditForm_exercise_id) {
            $this->assertAssignable(
                $this->therapistUserId(),
                (int) $this->exerciseEditForm_exercise_id,
                'exerciseEditForm_exercise_id',
            );
        }

        $data = new AddExerciseToSessionData(
            sessionId: $this->sessionId,
            exerciseId: (int) $this->exerciseEditForm_exercise_id,
            sets: $this->exerciseEditForm_sets,
            reps: $this->exerciseEditForm_reps,
            weight: $this->exerciseEditForm_weight,
            durationSeconds: $this->exerciseEditForm_duration_seconds,
            equipment: $this->exerciseEditForm_equipment,
            notes: $this->exerciseEditForm_notes,
            timesPerDay: $this->exerciseEditForm_times_per_day,
            daysPerWeek: $this->exerciseEditForm_days_per_week,
            side: $this->exerciseEditForm_side ?: null,
        );

        try {
            app(SessionExerciseService::class)->update($sessionExercise, $data);
        } catch (InvalidSessionExerciseException $exception) {
            throw ValidationException::withMessages([
                'exerciseEditForm_exercise_id' => $exception->getMessage(),
            ]);
        }

        $this->editingExerciseId = null;
        $this->notifySuccess('Exercise updated.');
    }

    /**
     * Ownership guard for the inline delete-confirm row.
     *
     * Same reasoning as editExercise(): set the id only after the
     * belongs-to-session check passes, so a tampered payload between
     * this confirm and removeExercise() still bounces off the locked
     * id and the second guard inside removeExercise().
     */
    public function confirmRemoveExercise(int $exerciseId): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->findOwnedSessionExercise($exerciseId);

        $this->gotoExercisePageFor($exerciseId);
        $this->deletingExerciseId = $exerciseId;
    }

    public function cancelRemoveExercise(): void
    {
        $this->deletingExerciseId = null;
    }

    public function removeExercise(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->deletingExerciseId === null) {
            return;
        }

        $session = $this->ensureSession();
        $this->authorize('update', $session);

        $sessionExercise = $this->findOwnedSessionExercise((int) $this->deletingExerciseId);

        app(SessionExerciseService::class)->remove($sessionExercise);

        $this->deletingExerciseId = null;

        if ($this->exercisePage > $this->exercisesLastPage) {
            $this->exercisePage = $this->exercisesLastPage;
        }

        $this->notifySuccess('Exercise removed.');
    }

    private function findOwnedSessionExercise(int $sessionExerciseId): SessionExercise
    {
        $sessionExercise = app(SessionExerciseService::class)->findById($sessionExerciseId);

        abort_unless(
            $sessionExercise !== null && (int) $sessionExercise->session_id === $this->sessionId,
            403,
        );

        return $sessionExercise;
    }

    private function gotoExercisePageFor(int $sessionExerciseId): void
    {
        $index = $this->exercises->search(
            static fn (SessionExercise $exercise): bool => $exercise->id === $sessionExerciseId
        );

        if ($index === false) {
            return;
        }

        $this->exercisePage = (int) floor(((int) $index) / max(1, $this->exercisePerPage)) + 1;
    }
}
