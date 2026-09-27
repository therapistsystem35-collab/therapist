<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Livewire;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Actions\AddExerciseToSessionAction;
use App\Domains\Sessions\Actions\DeleteSessionAction;
use App\Domains\Sessions\Actions\RemoveExerciseFromSessionAction;
use App\Domains\Sessions\Actions\UpdateExerciseInSessionAction;
use App\Domains\Sessions\Actions\UpdateSessionAction;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\DTO\UpdateSessionData;
use App\Domains\Sessions\Interface\Services\ISessionExerciseService;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Requests\SessionFormRules;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Finance\Interface\Services\ITransactionService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\HandlesPhysioExerciseWrite;
use App\Filament\Physio\Concerns\ManagesPhysioExerciseCreateForm;
use App\Filament\Physio\Patients\Concerns\GuardsClosedPhysioCase;
use App\Filament\Physio\Patients\Concerns\ManagesAssignedTemplates;
use App\Filament\Physio\Patients\Concerns\RecordsSessionPayment;
use Filament\Notifications\Notification;
use Livewire\WithFileUploads;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CaseSessionPanel extends Component
{
    use AuthorizesPhysioPatientAccess;
    use GuardsClosedPhysioCase;
    use HandlesPhysioExerciseWrite;
    use ManagesAssignedTemplates;
    use ManagesPhysioExerciseCreateForm;
    use NotifiesWithFilament;
    use RecordsSessionPayment;
    use WithFileUploads;

    public string $encryptedPatientId = '';

    public string $encryptedCaseId = '';

    public string $encryptedSessionId = '';

    /**
     * #[Locked] — security identifier. Set ONLY in mount() after the
     * patient-, case-, and session-ownership chain has been authorised.
     * Every mutating method reads this property to re-fetch the live model
     * via the computed properties below; the model itself is never
     * held on a public property (which would let the Livewire snapshot
     * be tampered to swap to an unrelated record).
     */
    #[Locked]
    public int $patientId = 0;

    #[Locked]
    public int $caseId = 0;

    #[Locked]
    public int $sessionId = 0;

    public string $sessionEdit_date = '';

    public ?int $sessionEdit_duration = null;

    public ?int $sessionEdit_pain_before = null;

    public ?int $sessionEdit_pain_after = null;

    public ?string $sessionEdit_progression = null;

    public ?string $sessionEdit_notes = null;

    public ?string $sessionEdit_feedback = null;

    public ?string $sessionEdit_treatment = null;

    public ?string $sessionTreatmentDraft = null;

    public bool $treatmentEditing = false;

    public bool $sessionTreatmentOpen = true;

    public bool $showDeleteSessionModal = false;

    public string $deleteSessionConfirmText = '';

    /** @var array{amount: string, transactionDate: string} */
    public array $paymentForm = [
        'amount' => '',
        'transactionDate' => '',
    ];

    public ?int $exerciseForm_exercise_id = null;

    public ?int $exerciseForm_sets = null;

    public ?int $exerciseForm_reps = null;

    public ?float $exerciseForm_weight = null;

    public ?int $exerciseForm_duration_seconds = null;

    public ?string $exerciseForm_equipment = null;

    public ?string $exerciseForm_notes = null;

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

    /** @var list<int> */
    private const EXERCISE_PER_PAGE_OPTIONS = [10, 25, 50];

    public function mount(int $patientId, int $caseId, int $sessionId): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorizePatientOwnership($patientId);

        $patient = app(IPatientService::class)
            ->findForTherapist($patientId, $this->therapistUserId());

        if (! $patient) {
            abort(404);
        }

        $this->authorizeCaseBelongsToPatient($caseId, (int) $patient->user_id);

        $case = app(IInjuryService::class)
            ->findForPatient($caseId, $patient->user_id);

        if (! $case) {
            abort(404);
        }

        $this->authorizeSessionBelongsToCase($sessionId, $caseId);

        $session = app(ISessionService::class)
            ->findById($sessionId);

        if (! $session || $session->injury_id !== $case->id) {
            abort(404);
        }

        $this->patientId = (int) $patient->id;
        $this->caseId = (int) $case->id;
        $this->sessionId = (int) $session->id;

        $this->encryptedPatientId = EncryptedId::encode($this->patientId);
        $this->encryptedCaseId = EncryptedId::encode($this->caseId);
        $this->encryptedSessionId = EncryptedId::encode($this->sessionId);

        $this->initSessionEditFields($session);
        $this->resetPaymentForm();
        $this->initializeAssignedTemplateSupport();

        $this->dispatch('session-panel-mounted', sessionId: $this->sessionId);
    }

    protected function templateAssignmentContext(): string
    {
        return 'session';
    }

    protected function templateAssignmentTargetId(): int
    {
        return $this->sessionId;
    }

    protected function assignedTemplatesList(): Collection
    {
        if ($this->sessionId <= 0) {
            return new Collection;
        }

        return app(IFormEntryService::class)->listForSession($this->sessionId);
    }

    /**
     * Computed Patient model — re-fetched on every render so the wire
     * snapshot never carries the model itself. Mirrors PatientProfile's
     * pattern. Returns null and lets the blade render an empty state
     * if the patient was deleted between requests; mutating methods
     * call ensurePatient() instead.
     */
    public function getPatientProperty(): ?Patient
    {
        if ($this->patientId <= 0) {
            return null;
        }

        return app(IPatientService::class)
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

        $case = app(IInjuryService::class)
            ->findForPatient($this->caseId, (int) $patient->user_id);

        return $case;
    }

    public function getSessionProperty(): ?WorkoutSession
    {
        if ($this->sessionId <= 0) {
            return null;
        }

        $session = app(ISessionService::class)->findById($this->sessionId);

        if ($session === null || $session->injury_id !== $this->caseId) {
            return null;
        }

        $session->load(['sessionExercises.exercise', 'therapist']);

        return $session;
    }

    /**
     * Derived Session Fees payment total for this session (description-linked).
     *
     * @return array{total: float, count: int}
     */
    public function getSessionPaymentSummaryProperty(): array
    {
        $patient = $this->patient;
        $session = $this->session;

        if ($patient === null || $session === null) {
            return ['total' => 0.0, 'count' => 0];
        }

        return app(ITransactionService::class)->sumSessionPayments(
            $this->therapistUserId(),
            $patient->fullName(),
            $session->session_date->format('Y-m-d'),
        );
    }


    public function getExercisesProperty(): Collection
    {
        if ($this->sessionId <= 0) {
            return new Collection;
        }

        return app(ISessionExerciseService::class)
            ->listForSession($this->sessionId);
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

    public function getAvailableExercisesForCreateProperty(): Collection
    {
        return $this->availableExercisesForSelect();
    }

    /**
     * Exercises not yet assigned to this session. When editing, pass the
     * current library exercise id so it remains selectable.
     */
    public function availableExercisesForSelect(?int $keepExerciseId = null): Collection
    {
        $assignedIds = $this->exercises
            ->pluck('exercise_id')
            ->filter(static fn ($id): bool => $id !== null)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($keepExerciseId !== null) {
            $assignedIds = $assignedIds->filter(
                static fn (int $id): bool => $id !== $keepExerciseId
            );
        }

        return app(IExerciseRepository::class)
            ->allOrderedByName()
            ->filter(static fn ($exercise): bool => ! $assignedIds->contains((int) $exercise->id))
            ->values();
    }

    public function initSessionEditFields(?WorkoutSession $session = null): void
    {
        $session ??= $this->session;
        if ($session === null) {
            return;
        }

        $this->sessionEdit_date = $session->session_date->format('Y-m-d');
        $this->sessionEdit_duration = $session->duration_minutes;
        $this->sessionEdit_pain_before = $session->pain_level_before;
        $this->sessionEdit_pain_after = $session->pain_level_after;
        $this->sessionEdit_progression = $session->progression_evaluation;
        $this->sessionEdit_notes = $session->notes;
        $this->sessionEdit_feedback = $session->feedback;
        $this->sessionEdit_treatment = $session->treatment;
    }

    public function editSession(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-session-modal');

            return;
        }

        $this->resetValidation([
            'sessionEdit_date',
            'sessionEdit_duration',
            'sessionEdit_pain_before',
            'sessionEdit_pain_after',
            'sessionEdit_progression',
            'sessionEdit_notes',
            'sessionEdit_feedback',
            'sessionEdit_treatment',
        ]);
        $this->initSessionEditFields();
    }

    public function resetEditSessionForm(): void
    {
        $this->resetValidation([
            'sessionEdit_date',
            'sessionEdit_duration',
            'sessionEdit_pain_before',
            'sessionEdit_pain_after',
            'sessionEdit_progression',
            'sessionEdit_notes',
            'sessionEdit_feedback',
            'sessionEdit_treatment',
        ]);
        $this->initSessionEditFields();
    }

    public function cancelSession(): void
    {
        $this->resetEditSessionForm();
        $this->dispatch('close-edit-session-modal');
    }

    public function startTreatmentEdit(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $session = $this->ensureSession();
        $this->resetValidation(['sessionTreatmentDraft']);
        $this->sessionTreatmentDraft = $session->treatment ?? '';
        $this->treatmentEditing = true;
        $this->sessionTreatmentOpen = true;
        $this->dispatch('session-treatment-focus', sessionId: $this->sessionId);
    }

    public function cancelTreatmentEdit(): void
    {
        $this->resetValidation(['sessionTreatmentDraft']);
        $this->sessionTreatmentDraft = null;
        $this->treatmentEditing = false;
    }

    public function saveTreatment(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $session = $this->ensureSession();

        $this->validate([
            'sessionTreatmentDraft' => ['nullable', 'string', 'max:5000'],
        ]);

        $treatment = $this->sessionTreatmentDraft === '' ? null : $this->sessionTreatmentDraft;

        $data = new UpdateSessionData(
            sessionDate: $session->session_date->format('Y-m-d'),
            durationMinutes: $session->duration_minutes,
            painLevelBefore: $session->pain_level_before,
            painLevelAfter: $session->pain_level_after,
            progressionEvaluation: $session->progression_evaluation,
            notes: $session->notes,
            feedback: $session->feedback,
            treatment: $treatment,
        );

        app(UpdateSessionAction::class)->execute($session, $data);

        $this->sessionEdit_treatment = $treatment;
        $this->sessionTreatmentDraft = null;
        $this->treatmentEditing = false;
        $this->notifySuccess('Treatment notes saved.');
    }

    public function saveSession(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-session-modal');

            return;
        }

        $session = $this->ensureSession();
        $case = $this->case;

        if ($case === null) {
            abort(404);
        }

        if ($this->sessionEdit_duration === 0) {
            $this->sessionEdit_duration = null;
        }

        $this->validate(
            array_merge(
                ['sessionEdit_date' => SessionFormRules::sessionDateRules($case)],
                SessionFormRules::sharedSessionFieldRules(
                    'sessionEdit',
                    withTreatment: true,
                    currentProgression: $this->sessionEdit_progression,
                ),
            ),
            [
                'sessionEdit_date.required' => 'Session date is required.',
                'sessionEdit_duration.min' => 'Duration must be at least 1 minute.',
                'sessionEdit_duration.max' => 'Duration may not be greater than 480 minutes.',
                'sessionEdit_pain_before.min' => 'Pain before must be between 0 and 10.',
                'sessionEdit_pain_before.max' => 'Pain before must be between 0 and 10.',
                'sessionEdit_pain_after.min' => 'Pain after must be between 0 and 10.',
                'sessionEdit_pain_after.max' => 'Pain after must be between 0 and 10.',
                'sessionEdit_progression.in' => 'Select a valid progression evaluation.',
            ],
        );

        $data = new UpdateSessionData(
            sessionDate: $this->sessionEdit_date,
            durationMinutes: $this->sessionEdit_duration,
            painLevelBefore: $this->sessionEdit_pain_before,
            painLevelAfter: $this->sessionEdit_pain_after,
            progressionEvaluation: $this->sessionEdit_progression === '' ? null : $this->sessionEdit_progression,
            notes: $this->sessionEdit_notes === '' ? null : $this->sessionEdit_notes,
            feedback: $this->sessionEdit_feedback === '' ? null : $this->sessionEdit_feedback,
            treatment: $this->sessionEdit_treatment === '' ? null : $this->sessionEdit_treatment,
        );

        app(UpdateSessionAction::class)->execute($session, $data);

        $this->resetEditSessionForm();
        $this->notifySuccess('Session updated successfully.');
        $this->dispatch('session-updated');
        $this->dispatch('close-edit-session-modal');
    }

    public function openDeleteSessionModal(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->deleteSessionConfirmText = '';
        $this->showDeleteSessionModal = true;
    }

    public function closeDeleteSessionModal(): void
    {
        $this->deleteSessionConfirmText = '';
        $this->showDeleteSessionModal = false;
    }

    public function resetPaymentForm(): void
    {
        $this->resetValidation();
        $session = $this->session;
        $this->paymentForm = [
            'amount' => '',
            'transactionDate' => $session?->session_date?->format('Y-m-d') ?? '',
        ];
    }

    public function preparePaymentModal(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->resetValidation();
        $this->dispatch('open-session-payment-modal', sessionId: $this->sessionId);
    }

    public function saveSessionPayment(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $session = $this->ensureSession();
        $patient = $this->patient;

        if ($patient === null) {
            abort(404);
        }

        try {
            $this->validate(array_merge(
                $this->paymentDisplayAmountRules('paymentForm.amount'),
                ['paymentForm.transactionDate' => ['required', 'date']],
            ), array_merge(
                $this->paymentDisplayAmountMessages('paymentForm.amount'),
                ['paymentForm.transactionDate.required' => 'Payment date is required.'],
            ));
        } catch (ValidationException $e) {
            $this->notifyPaymentValidationFailure($e);
            throw $e;
        }

        try {
            $storageAmount = $this->resolvePaymentStorageAmount($this->paymentForm['amount']);
        } catch (ValidationException $e) {
            $mapped = ValidationException::withMessages([
                'paymentForm.amount' => $e->errors()['amount'] ?? [$this->paymentStorageAmountFailureMessage()],
            ]);
            $this->notifyPaymentValidationFailure($mapped);
            throw $mapped;
        }

        $sessionDate = $session->session_date->format('Y-m-d');
        $recorded = $this->recordSessionPayment(
            patientName: $patient->fullName(),
            sessionDate: $sessionDate,
            storageAmount: $storageAmount,
            transactionDate: $this->paymentForm['transactionDate'],
            failureTitle: 'Payment could not be recorded',
        );

        if (! $recorded) {
            return;
        }

        $this->resetPaymentForm();
        $this->notifySuccess('Payment recorded successfully.');
        $this->dispatch('close-session-payment-modal');
    }

    public function deleteSession(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->deleteSessionConfirmText !== 'DELETE') {
            return;
        }

        $session = $this->ensureSession();

        $this->authorizePatientOwnership($this->patientId);
        $this->authorizeCaseBelongsToPatient($this->caseId, (int) $this->patient->user_id);
        $this->authorizeSessionBelongsToCase($session->id, $this->caseId);

        app(DeleteSessionAction::class)->execute($session->id);

        $this->notifySuccess('Session deleted successfully.');
        $this->showDeleteSessionModal = false;
        $this->deleteSessionConfirmText = '';
        $this->dispatch('session-deleted', sessionId: $session->id);
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if ($this->validateCreateExerciseProperty($propertyName)) {
            return;
        }

        if (! str_starts_with($propertyName, 'exerciseForm_')) {
            return;
        }

        $this->validateOnly($propertyName, SessionFormRules::exerciseFormRules('exerciseForm'), $this->exerciseFormMessages());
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
        $this->dispatch('open-add-session-exercise-modal');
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
    }

    public function saveExercise(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $session = $this->ensureSession();

        $this->validate(SessionFormRules::exerciseFormRules('exerciseForm'), $this->exerciseFormMessages());

        $duplicateExists = SessionExercise::query()
            ->where('session_id', $session->id)
            ->where('exercise_id', (int) $this->exerciseForm_exercise_id)
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'exerciseForm_exercise_id' => 'This exercise is already assigned to the session.',
            ]);
        }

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

        app(AddExerciseToSessionAction::class)->execute($data);

        $this->resetCreateExerciseForm();
        $this->exercisePage = $this->exercisesLastPage;
        $this->notifySuccess('Exercise added.');
        $this->dispatch('close-add-session-exercise-modal');
    }

    /**
     * Ownership guard for the inline exercise editor.
     *
     * The previous implementation set $editingExerciseId from a plain
     * wire:click and trusted it on the subsequent updateExercise()
     * call. A tampered Livewire payload could swap the id to a
     * SessionExercise belonging to a different session (and therefore
     * a different therapist). The findOrFail + session-ownership
     * abort below is the authoritative belongs-to-session check; the
     * #[Locked] attribute on $editingExerciseId is the defence in
     * depth that stops the client from rewriting the id between this
     * call and the next.
     */
    public function editExercise(int $exerciseId): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $exercise = SessionExercise::findOrFail($exerciseId);
        abort_unless(
            (int) $exercise->session_id === $this->sessionId,
            403
        );

        $this->gotoExercisePageFor($exerciseId);
        $this->editingExerciseId = $exerciseId;
        $this->exerciseEditForm_exercise_id = $exercise->exercise_id;
        $this->exerciseEditForm_sets = $exercise->sets;
        $this->exerciseEditForm_reps = $exercise->reps;
        $this->exerciseEditForm_weight = $exercise->weight;
        $this->exerciseEditForm_duration_seconds = $exercise->duration_seconds;
        $this->exerciseEditForm_equipment = $exercise->eequipment;
        $this->exerciseEditForm_notes = $exercise->notes;
    }

    public function cancelEditExercise(): void
    {
        $this->editingExerciseId = null;
    }

    public function updateExercise(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->editingExerciseId === null) {
            return;
        }

        $this->validate(SessionFormRules::exerciseFormRules('exerciseEditForm'));

        // Re-run the ownership guard — defence-in-depth in case the
        // session id changed between editExercise() and the save click.
        $sessionExercise = SessionExercise::findOrFail($this->editingExerciseId);
        abort_unless(
            (int) $sessionExercise->session_id === $this->sessionId,
            403
        );

        if ((int) $sessionExercise->exercise_id !== (int) $this->exerciseEditForm_exercise_id) {
            $duplicateExists = SessionExercise::query()
                ->where('session_id', $this->sessionId)
                ->where('exercise_id', (int) $this->exerciseEditForm_exercise_id)
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'exerciseEditForm_exercise_id' => 'This exercise is already assigned to the session.',
                ]);
            }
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
        );

        app(UpdateExerciseInSessionAction::class)->execute($sessionExercise, $data);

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

        $exercise = SessionExercise::findOrFail($exerciseId);
        abort_unless(
            (int) $exercise->session_id === $this->sessionId,
            403
        );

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

        $sessionExercise = SessionExercise::findOrFail($this->deletingExerciseId);
        abort_unless(
            (int) $sessionExercise->session_id === $this->sessionId,
            403
        );

        app(RemoveExerciseFromSessionAction::class)->execute($sessionExercise);

        $this->deletingExerciseId = null;

        if ($this->exercisePage > $this->exercisesLastPage) {
            $this->exercisePage = $this->exercisesLastPage;
        }

        $this->notifySuccess('Exercise removed.');
    }

    /**
     * @return array<string, string>
     */
    private function exerciseFormMessages(): array
    {
        return [
            'exerciseForm_exercise_id.required' => 'Please select an exercise.',
            'exerciseForm_exercise_id.exists' => 'The selected exercise is invalid.',
            'exerciseForm_sets.min' => 'Sets must be at least 1.',
            'exerciseForm_sets.max' => 'Sets cannot exceed 20.',
            'exerciseForm_reps.min' => 'Reps must be at least 1.',
            'exerciseForm_reps.max' => 'Reps cannot exceed 500.',
            'exerciseForm_duration_seconds.min' => 'Duration must be at least 1 second.',
            'exerciseForm_duration_seconds.max' => 'Duration cannot exceed 86,400 seconds.',
            'exerciseForm_weight.min' => 'Weight cannot be negative.',
            'exerciseForm_weight.max' => 'Weight cannot exceed 1,000 kg.',
            'exerciseForm_equipment.max' => 'Equipment cannot exceed 255 characters.',
            'exerciseForm_notes.max' => 'Notes cannot exceed 1,000 characters.',
        ];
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

    /**
     * Mutating-method guard. Re-fetches the WorkoutSession via the
     * computed property and aborts cleanly when the record is gone
     * (e.g. concurrent delete). Use this in every method that
     * persists changes — never trust the wire payload to still
     * resolve to the live row.
     */
    private function ensureSession(): WorkoutSession
    {
        $session = $this->session;
        if ($session === null) {
            abort(404);
        }

        return $session;
    }

    private function notifyPaymentValidationFailure(ValidationException $exception): void
    {
        $messages = collect($exception->errors())
            ->flatten()
            ->take(3)
            ->implode("\n");

        Notification::make()
            ->title('Could not record payment')
            ->body($messages !== '' ? $messages : 'Please check the highlighted fields.')
            ->danger()
            ->send();
    }

    public function render(): View
    {
        return view('filament.physio.patients.livewire.case-session-panel');
    }
}
