<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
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
use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Filament\Physio\Patients\Concerns\ManagesTemplateAssessments;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;

class PatientSessionDetail extends Page
{
    use AuthorizesPhysioPatientAccess;
    use DecryptsRouteIds;
    use ManagesTemplateAssessments;

    public string $encryptedPatientId = '';

    public string $encryptedCaseId = '';

    public string $encryptedSessionId = '';

    /**
     * #[Locked] — security identifier. Set ONLY in mount() after the
     * encrypted query-string id has been decoded and the patient-,
     * case-, and session-ownership chain has been authorised. Every
     * mutating method reads this property to re-fetch the live model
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

    protected static ?string $slug = 'patients/session';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.patients.sessions.detail';

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    public bool $editingSession = false;

    public string $sessionEdit_date = '';

    public ?int $sessionEdit_duration = null;

    public ?int $sessionEdit_pain_before = null;

    public ?int $sessionEdit_pain_after = null;

    public ?string $sessionEdit_progression = null;

    public ?string $sessionEdit_notes = null;

    public bool $showDeleteSessionModal = false;

    public string $deleteSessionConfirmText = '';

    public bool $showAddExercise = false;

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

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = $this->decryptPatientId();
        $caseId = $this->decryptCaseId();
        $sessionId = $this->decryptSessionId();

        $this->encryptedPatientId = EncryptedId::encode($patientId);
        $this->encryptedCaseId = EncryptedId::encode($caseId);
        $this->encryptedSessionId = EncryptedId::encode($sessionId);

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

        $this->initSessionEditFields($session);
        $this->initializeAssessments();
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

    public function getExercisesProperty(): Collection
    {
        if ($this->sessionId <= 0) {
            return new Collection;
        }

        return app(ISessionExerciseService::class)
            ->listForSession($this->sessionId);
    }

    public function getAvailableExercisesProperty(): Collection
    {
        return app(IExerciseRepository::class)->allOrderedByName();
    }

    protected function assessmentLevel(): string
    {
        return 'session';
    }

    protected function fetchAssessments(): Collection
    {
        return app(IFormEntryService::class)->listForSession($this->sessionId);
    }

    protected function buildFormEntryData(): CreateFormEntryData
    {
        $session = $this->session;
        if ($session === null) {
            abort(404);
        }

        return new CreateFormEntryData(
            templateId: (int) $this->selectedTemplateId,
            therapistId: (int) auth()->id(),
            patientUserId: (int) $this->patient->user_id,
            injuryId: $session->injury_id,
            sessionId: $session->id,
            answers: $this->formAnswers,
        );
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
    }

    public function editSession(): void
    {
        $this->editingSession = true;
    }

    public function cancelSession(): void
    {
        $this->editingSession = false;
        $this->initSessionEditFields();
    }

    public function saveSession(): void
    {
        $session = $this->ensureSession();

        if ($this->sessionEdit_duration === 0) {
            $this->sessionEdit_duration = null;
        }

        $this->validate([
            'sessionEdit_date' => ['required', 'date'],
            'sessionEdit_duration' => ['nullable', 'integer', 'min:1', 'max:480'],
            'sessionEdit_pain_before' => ['nullable', 'integer', 'min:0', 'max:10'],
            'sessionEdit_pain_after' => ['nullable', 'integer', 'min:0', 'max:10'],
            'sessionEdit_progression' => ['nullable', 'string', 'max:500'],
            'sessionEdit_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $data = new UpdateSessionData(
            sessionDate: $this->sessionEdit_date,
            durationMinutes: $this->sessionEdit_duration,
            painLevelBefore: $this->sessionEdit_pain_before,
            painLevelAfter: $this->sessionEdit_pain_after,
            progressionEvaluation: $this->sessionEdit_progression === '' ? null : $this->sessionEdit_progression,
            notes: $this->sessionEdit_notes === '' ? null : $this->sessionEdit_notes,
        );

        app(UpdateSessionAction::class)->execute($session, $data);

        $this->editingSession = false;
        $this->dispatch('notify', message: 'Session updated successfully.');
    }

    public function openDeleteSessionModal(): void
    {
        $this->deleteSessionConfirmText = '';
        $this->showDeleteSessionModal = true;
    }

    public function closeDeleteSessionModal(): void
    {
        $this->deleteSessionConfirmText = '';
        $this->showDeleteSessionModal = false;
    }

    public function deleteSession(): void
    {
        if ($this->deleteSessionConfirmText !== 'DELETE') {
            return;
        }

        $session = $this->ensureSession();

        $this->authorizePatientOwnership($this->patientId);
        $this->authorizeCaseBelongsToPatient($this->caseId, (int) $this->patient->user_id);
        $this->authorizeSessionBelongsToCase($session->id, $this->caseId);

        app(DeleteSessionAction::class)->execute($session->id);

        session()->flash('success', 'Session deleted successfully.');

        $this->redirect(
            PatientCaseDetail::getUrl([
                'patient_id' => $this->encryptedPatientId,
                'case_id' => $this->encryptedCaseId,
            ], panel: 'physio')
        );
    }

    public function showAddExerciseForm(): void
    {
        $this->showAddExercise = true;
        $this->editingExerciseId = null;
        $this->exerciseForm_exercise_id = null;
        $this->exerciseForm_sets = null;
        $this->exerciseForm_reps = null;
        $this->exerciseForm_weight = null;
        $this->exerciseForm_duration_seconds = null;
        $this->exerciseForm_equipment = null;
        $this->exerciseForm_notes = null;
    }

    public function cancelAddExercise(): void
    {
        $this->showAddExercise = false;
    }

    public function saveExercise(): void
    {
        $session = $this->ensureSession();

        $this->validate([
            'exerciseForm_exercise_id' => ['required', 'integer', 'exists:exercise,id'],
            'exerciseForm_sets' => ['nullable', 'integer', 'min:1'],
            'exerciseForm_reps' => ['nullable', 'integer', 'min:1'],
            'exerciseForm_weight' => ['nullable', 'numeric', 'min:0'],
            'exerciseForm_duration_seconds' => ['nullable', 'integer', 'min:1'],
            'exerciseForm_equipment' => ['nullable', 'string', 'max:255'],
            'exerciseForm_notes' => ['nullable', 'string', 'max:1000'],
        ]);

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

        $this->showAddExercise = false;
        $this->dispatch('notify', message: 'Exercise added.');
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
        $exercise = SessionExercise::findOrFail($exerciseId);
        abort_unless(
            (int) $exercise->session_id === $this->sessionId,
            403
        );

        $this->editingExerciseId = $exerciseId;
        $this->showAddExercise = false;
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
        if ($this->editingExerciseId === null) {
            return;
        }

        $this->validate([
            'exerciseEditForm_exercise_id' => ['required', 'integer', 'exists:exercise,id'],
            'exerciseEditForm_sets' => ['nullable', 'integer', 'min:1'],
            'exerciseEditForm_reps' => ['nullable', 'integer', 'min:1'],
            'exerciseEditForm_weight' => ['nullable', 'numeric', 'min:0'],
            'exerciseEditForm_duration_seconds' => ['nullable', 'integer', 'min:1'],
            'exerciseEditForm_equipment' => ['nullable', 'string', 'max:255'],
            'exerciseEditForm_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        // Re-run the ownership guard — defence-in-depth in case the
        // session id changed between editExercise() and the save click.
        $sessionExercise = SessionExercise::findOrFail($this->editingExerciseId);
        abort_unless(
            (int) $sessionExercise->session_id === $this->sessionId,
            403
        );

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
        $this->dispatch('notify', message: 'Exercise updated.');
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
        $exercise = SessionExercise::findOrFail($exerciseId);
        abort_unless(
            (int) $exercise->session_id === $this->sessionId,
            403
        );

        $this->deletingExerciseId = $exerciseId;
    }

    public function cancelRemoveExercise(): void
    {
        $this->deletingExerciseId = null;
    }

    public function removeExercise(): void
    {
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
        $this->dispatch('notify', message: 'Exercise removed.');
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
}
