<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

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
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Filament\Physio\Patients\Concerns\ManagesTemplateAssessments;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class PatientSessionDetail extends Page
{
    use AuthorizesPhysioPatientAccess;
    use DecryptsRouteIds;
    use ManagesTemplateAssessments;

    public string $encryptedPatientId = '';

    public string $encryptedCaseId = '';

    public string $encryptedSessionId = '';

    protected static ?string $slug = 'patients/session';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.patients.sessions.detail';

    protected static ?string $title = '';

    protected ?string $heading = '';

    protected ?string $subheading = '';

    public Patient $patient;

    public Injury $case;

    public WorkoutSession $session;

    public bool $editingSession = false;

    public string $sessionEdit_date = '';

    public ?int $sessionEdit_duration = null;

    public ?int $sessionEdit_pain_before = null;

    public ?int $sessionEdit_pain_after = null;

    public ?string $sessionEdit_progression = null;

    public ?string $sessionEdit_notes = null;

    public bool $showDeleteSessionModal = false;

    public string $deleteSessionConfirmText = '';

    /** @var Collection<int, \App\Domains\Sessions\Models\SessionExercise> */
    public Collection $exercises;

    /** @var Collection<int, \App\Domains\Exercises\Models\Exercise> */
    public Collection $availableExercises;

    public bool $showAddExercise = false;

    public ?int $exerciseForm_exercise_id = null;

    public ?int $exerciseForm_sets = null;

    public ?int $exerciseForm_reps = null;

    public ?float $exerciseForm_weight = null;

    public ?int $exerciseForm_duration_seconds = null;

    public ?string $exerciseForm_equipment = null;

    public ?string $exerciseForm_notes = null;

    public ?int $editingExerciseId = null;

    public ?int $exerciseEditForm_exercise_id = null;

    public ?int $exerciseEditForm_sets = null;

    public ?int $exerciseEditForm_reps = null;

    public ?float $exerciseEditForm_weight = null;

    public ?int $exerciseEditForm_duration_seconds = null;

    public ?string $exerciseEditForm_equipment = null;

    public ?string $exerciseEditForm_notes = null;

    public ?int $deletingExerciseId = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->exercises = new Collection;
        $this->availableExercises = new Collection;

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

        $this->patient = $patient;

        $this->authorizeCaseBelongsToPatient($caseId, (int) $this->patient->user_id);

        $case = app(IInjuryService::class)
            ->findForPatient($caseId, $this->patient->user_id);

        if (! $case) {
            abort(404);
        }

        $this->case = $case;

        $this->authorizeSessionBelongsToCase($sessionId, $caseId);

        $session = app(ISessionService::class)
            ->findById($sessionId);

        if (! $session || $session->injury_id !== $this->case->id) {
            abort(404);
        }

        $this->session = $session;
        $this->session->load(['sessionExercises.exercise', 'therapist']);

        $this->initSessionEditFields();
        $this->loadExercises();
        $this->loadAvailableExercises();
        $this->initializeAssessments();
    }

    protected function assessmentLevel(): string
    {
        return 'session';
    }

    protected function fetchAssessments(): Collection
    {
        return app(IFormEntryService::class)->listForSession($this->session->id);
    }

    protected function buildFormEntryData(): CreateFormEntryData
    {
        return new CreateFormEntryData(
            templateId: (int) $this->selectedTemplateId,
            therapistId: (int) auth()->id(),
            patientUserId: (int) $this->patient->user_id,
            injuryId: $this->session->injury_id,
            sessionId: $this->session->id,
            answers: $this->formAnswers,
        );
    }

    public function initSessionEditFields(): void
    {
        $this->sessionEdit_date = $this->session->session_date->format('Y-m-d');
        $this->sessionEdit_duration = $this->session->duration_minutes;
        $this->sessionEdit_pain_before = $this->session->pain_level_before;
        $this->sessionEdit_pain_after = $this->session->pain_level_after;
        $this->sessionEdit_progression = $this->session->progression_evaluation;
        $this->sessionEdit_notes = $this->session->notes;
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

        app(UpdateSessionAction::class)->execute($this->session, $data);

        $this->session = $this->session->fresh();
        $this->session->load(['sessionExercises.exercise', 'therapist']);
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

        $this->authorizePatientOwnership((int) $this->patient->id);
        $this->authorizeCaseBelongsToPatient($this->case->id, (int) $this->patient->user_id);
        $this->authorizeSessionBelongsToCase($this->session->id, $this->case->id);

        app(DeleteSessionAction::class)->execute($this->session->id);

        session()->flash('success', 'Session deleted successfully.');

        $this->redirect(
            PatientCaseDetail::getUrl([
                'patient_id' => $this->encryptedPatientId,
                'case_id' => $this->encryptedCaseId,
            ], panel: 'physio')
        );
    }

    public function loadExercises(): void
    {
        $this->exercises = app(ISessionExerciseService::class)
            ->listForSession($this->session->id);
    }

    public function loadAvailableExercises(): void
    {
        $this->availableExercises = app(IExerciseRepository::class)
            ->allOrderedByName();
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
            sessionId: $this->session->id,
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
        $this->loadExercises();
        $this->dispatch('notify', message: 'Exercise added.');
    }

    public function editExercise(int $id): void
    {
        $ex = app(ISessionExerciseService::class)->findById($id);

        if (! $ex) {
            return;
        }

        $this->editingExerciseId = $id;
        $this->showAddExercise = false;
        $this->exerciseEditForm_exercise_id = $ex->exercise_id;
        $this->exerciseEditForm_sets = $ex->sets;
        $this->exerciseEditForm_reps = $ex->reps;
        $this->exerciseEditForm_weight = $ex->weight;
        $this->exerciseEditForm_duration_seconds = $ex->duration_seconds;
        $this->exerciseEditForm_equipment = $ex->eequipment;
        $this->exerciseEditForm_notes = $ex->notes;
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

        $sessionExercise = app(ISessionExerciseService::class)
            ->findById($this->editingExerciseId);

        if (! $sessionExercise) {
            return;
        }

        $data = new AddExerciseToSessionData(
            sessionId: $this->session->id,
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
        $this->loadExercises();
        $this->dispatch('notify', message: 'Exercise updated.');
    }

    public function confirmRemoveExercise(int $id): void
    {
        $this->deletingExerciseId = $id;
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

        $sessionExercise = app(ISessionExerciseService::class)
            ->findById($this->deletingExerciseId);

        if (! $sessionExercise) {
            return;
        }

        app(RemoveExerciseFromSessionAction::class)->execute($sessionExercise);

        $this->deletingExerciseId = null;
        $this->loadExercises();
        $this->dispatch('notify', message: 'Exercise removed.');
    }
}
