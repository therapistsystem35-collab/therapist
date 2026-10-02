<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Livewire;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\ExercisePickerFilterOptions;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\Exceptions\InvalidSessionExerciseException;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Requests\SessionFormRules;
use App\Domains\Sessions\Services\SessionExerciseService;
use App\Domains\Sessions\Services\SessionService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\HandlesPhysioExerciseWrite;
use App\Filament\Physio\Concerns\ManagesPhysioExerciseCreateForm;
use App\Filament\Physio\Patients\Concerns\GuardsAssignableExercise;
use App\Filament\Physio\Patients\Concerns\GuardsClosedPhysioCase;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\WithFileUploads;

final class SessionExerciseLogModal extends Component
{
    use AuthorizesPhysioPatientAccess;
    use GuardsAssignableExercise;
    use GuardsClosedPhysioCase;
    use HandlesPhysioExerciseWrite;
    use ManagesPhysioExerciseCreateForm;
    use NotifiesWithFilament;
    use WithFileUploads;

    /**
     * #[Locked] — security identifier. Set ONLY in mount() after the
     * patient-, case-, and session-ownership chain has been authorised.
     */
    #[Locked]
    public int $patientId = 0;

    #[Locked]
    public int $caseId = 0;

    #[Locked]
    public int $sessionId = 0;

    public ?int $exerciseForm_exercise_id = null;

    public ?int $exerciseForm_sets = null;

    public ?int $exerciseForm_reps = null;

    public ?float $exerciseForm_weight = null;

    public ?int $exerciseForm_duration_seconds = null;

    public ?string $exerciseForm_equipment = null;

    public ?string $exerciseForm_notes = null;

    public string $exercisePickerSearch = '';

    /**
     * "Find by" filters for the picker. Always stored sanitized against
     * exercisePickerFilterOptions (unknown value => ''). They survive a
     * successful save so several exercises from one area can be added in a
     * row; resetExercisePickerFilters() clears them when the modal is closed.
     */
    public string $exercisePickerBodyArea = '';

    public string $exercisePickerTargetMuscle = '';

    public const int EXERCISE_PICKER_LIMIT = 40;

    public function mount(int $patientId, int $caseId, int $sessionId): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorizePatientOwnership($patientId);

        $patient = app(PatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());

        if (! $patient) {
            abort(404);
        }

        $this->authorizeCaseBelongsToPatient($caseId, (int) $patient->user_id);

        $case = app(InjuryService::class)
            ->findForPatient($caseId, $patient->user_id);

        if (! $case) {
            abort(404);
        }

        $this->authorizeSessionBelongsToCase($sessionId, $caseId);

        $session = app(SessionService::class)
            ->findById($sessionId);

        if (! $session || $session->injury_id !== $case->id) {
            abort(404);
        }

        $this->patientId = (int) $patient->id;
        $this->caseId = (int) $case->id;
        $this->sessionId = (int) $session->id;

        $this->resetCreateExerciseForm();
    }

    public function getPatientProperty(): ?Patient
    {
        if ($this->patientId <= 0) {
            return null;
        }

        return app(PatientService::class)
            ->findForTherapist($this->patientId, $this->therapistUserId());
    }

    public function getCaseProperty(): ?Injury
    {
        if ($this->caseId <= 0 || $this->patientId <= 0) {
            return null;
        }

        $patient = $this->patient;
        if ($patient === null) {
            return null;
        }

        return app(InjuryService::class)
            ->findForPatient($this->caseId, (int) $patient->user_id);
    }

    public function getSessionProperty(): ?WorkoutSession
    {
        if ($this->sessionId <= 0) {
            return null;
        }

        $session = app(SessionService::class)->findById($this->sessionId);

        if ($session === null || $session->injury_id !== $this->caseId) {
            return null;
        }

        return $session;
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
     * Exercises not yet assigned to this session, narrowed by the picker's
     * search and "Find by" filters. Assigned ids are excluded in SQL, before
     * the cap.
     */
    public function availableExercisesForSelect(): Collection
    {
        $assignedIds = $this->exercises
            ->pluck('exercise_id')
            ->filter(static fn ($id): bool => $id !== null)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        return app(ExerciseRepository::class)->paginateOrSearchForPhysioSessionPicker(
            $this->therapistUserId(),
            $this->exercisePickerSearch,
            self::EXERCISE_PICKER_LIMIT,
            $this->exercisePickerBodyArea,
            $this->exercisePickerTargetMuscle,
            $assignedIds,
        );
    }

    public function getExercisePickerFilterOptionsProperty(): ExercisePickerFilterOptions
    {
        return ExercisePickerFilterOptions::fromPairs(
            app(ExerciseRepository::class)->physioSessionPickerTaxonomyPairs($this->therapistUserId())
        );
    }

    /**
     * Rows for the combobox: id, name and the muted "Body area · Muscle" line.
     *
     * @return list<array{id: int, name: string, meta: string}>
     */
    public function exercisePickerRows(): array
    {
        return $this->availableExercisesForSelect()
            ->map(static fn ($exercise): array => [
                'id' => (int) $exercise->id,
                'name' => (string) $exercise->name,
                'meta' => ExercisePickerFilterOptions::rowMeta($exercise->body_area, $exercise->target_munscle),
            ])
            ->values()
            ->all();
    }

    /**
     * Search + "Find by" filters. Filters are sanitized against the
     * therapist's own option lists; an unknown value is treated as no filter.
     *
     * @return list<array{id: int, name: string, meta: string}>
     */
    #[Renderless]
    public function searchSessionExerciseOptions(string $search = '', string $bodyArea = '', string $targetMuscle = ''): array
    {
        $options = $this->exercisePickerFilterOptions;

        $this->exercisePickerSearch = $search;
        $this->exercisePickerBodyArea = $options->sanitizeBodyArea($bodyArea);
        $this->exercisePickerTargetMuscle = $options->sanitizeTargetMuscle($this->exercisePickerBodyArea, $targetMuscle);

        return $this->exercisePickerRows();
    }

    /**
     * Called by the modal when the therapist closes it (not after a save).
     * Returns the unfiltered rows so the next open starts clean.
     *
     * @return list<array{id: int, name: string, meta: string}>
     */
    #[Renderless]
    public function resetExercisePickerFilters(): array
    {
        $this->exercisePickerSearch = '';
        $this->exercisePickerBodyArea = '';
        $this->exercisePickerTargetMuscle = '';

        return $this->exercisePickerRows();
    }

    /**
     * Label for a selected id that is not in the combobox's current option
     * list (draft restore, create-exercise cascade). Only exercises this
     * therapist may assign resolve, so the id cannot be used to read names
     * from another therapist's library.
     */
    #[Renderless]
    public function sessionExerciseOptionLabel(int $exerciseId): ?string
    {
        $repo = app(ExerciseRepository::class);

        if (! $repo->isAssignableByPhysio($this->therapistUserId(), $exerciseId)) {
            return null;
        }

        return $repo->findById($exerciseId)?->name;
    }

    /**
     * Open path: Livewire event from the session panel toolbar (or after
     * create-exercise cascade). Asserts the case is open, then dispatches a
     * distinct browser event Alpine uses to show the modal.
     */
    #[On('open-add-session-exercise-modal')]
    public function prepareAddExerciseModal(mixed $skipReset = false): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->dispatch('add-session-exercise-modal-opened', skipReset: (bool) $skipReset);
    }

    #[On('open-session-create-exercise-modal')]
    public function prepareCreateExerciseModal(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->dispatch('session-create-exercise-modal-opened');
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if ($this->validateCreateExerciseProperty($propertyName)) {
            return;
        }

        if (! str_starts_with($propertyName, 'exerciseForm_')) {
            return;
        }

        $this->validateOnly(
            $propertyName,
            SessionFormRules::exerciseFormRules('exerciseForm'),
            SessionFormRules::exerciseFormMessages('exerciseForm'),
        );
    }

    public function submitCreateExercise(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $exercise = $this->persistPhysioExerciseFromCreateForm();
        $uploadError = $this->uploadCreateDocumentsForExercise((int) $exercise->id);

        $this->resetCreateForm();
        $this->exerciseForm_exercise_id = (int) $exercise->id;

        if ($uploadError !== null) {
            $this->notifyError($exercise->name.' was saved, but an attachment failed: '.$uploadError);
        } else {
            $this->notifySuccess($exercise->name.' was saved to your library.');
        }

        $this->dispatch('close-session-create-exercise-modal');
        $this->dispatch('open-add-session-exercise-modal', skipReset: true);
    }

    public function resetCreateExerciseForm(): void
    {
        $this->resetValidation();
        $this->exerciseForm_exercise_id = null;
        $this->exerciseForm_sets = null;
        $this->exerciseForm_reps = null;
        $this->exerciseForm_weight = null;
        $this->exerciseForm_duration_seconds = null;
        $this->exerciseForm_equipment = null;
        $this->exerciseForm_notes = null;
        $this->exercisePickerSearch = '';
    }

    public function saveExercise(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $session = $this->ensureSession();
        $this->authorize('update', $session);

        $this->validate(
            SessionFormRules::exerciseFormRules('exerciseForm'),
            SessionFormRules::exerciseFormMessages('exerciseForm'),
        );

        $this->assertAssignable(
            $this->therapistUserId(),
            (int) $this->exerciseForm_exercise_id,
            'exerciseForm_exercise_id',
        );

        $data = new AddExerciseToSessionData(
            sessionId: $session->id,
            exerciseId: (int) $this->exerciseForm_exercise_id,
            sets: $this->exerciseForm_sets,
            reps: $this->exerciseForm_reps,
            weight: $this->exerciseForm_weight,
            durationSeconds: $this->exerciseForm_duration_seconds,
            equipment: $this->exerciseForm_equipment,
            notes: $this->exerciseForm_notes,
        );

        try {
            app(SessionExerciseService::class)->add($data);
        } catch (InvalidSessionExerciseException $exception) {
            throw ValidationException::withMessages([
                'exerciseForm_exercise_id' => $exception->getMessage(),
            ]);
        }

        $this->resetCreateExerciseForm();
        $this->notifySuccess('Exercise added.');
        $this->dispatch('session-exercises-changed');
        $this->dispatch('close-add-session-exercise-modal');
    }

    private function ensureSession(): WorkoutSession
    {
        $session = $this->session;
        if ($session === null) {
            abort(404);
        }

        return $session;
    }

    public function render(): View
    {
        return view('filament.physio.patients.livewire.session-exercise-log-modal');
    }
}
