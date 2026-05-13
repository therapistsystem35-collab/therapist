<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Pages;

use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Actions\UpdateSessionAction;
use App\Domains\Sessions\DTO\UpdateSessionData;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;
use Filament\Facades\Filament;
use Filament\Pages\Page;

class PatientSessionDetail extends Page
{
    protected static ?string $slug = 'patients/session';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.Patient.patient-session-detail';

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

    public bool $showDeleteConfirm = false;

    public static function canAccess(): bool
    {
        return auth()->user()?->isPhysioTherapist() ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $patientId = request()->query('patient_id');
        $caseId = request()->query('case_id');
        $sessionId = request()->query('session_id');

        if (! $patientId || ! $caseId || ! $sessionId) {
            abort(404);
        }

        $patient = app(IPatientService::class)
            ->findForTherapist((int) $patientId, (int) auth()->id());

        if (! $patient) {
            abort(404);
        }

        $this->patient = $patient;

        $case = app(IInjuryService::class)
            ->findForPatient((int) $caseId, $this->patient->user_id);

        if (! $case) {
            abort(404);
        }

        $this->case = $case;

        $session = app(ISessionService::class)
            ->findById((int) $sessionId);

        if (! $session || $session->injury_id !== $this->case->id) {
            abort(404);
        }

        $this->session = $session;
        $this->session->load(['sessionExercises.exercise', 'documents', 'therapist']);

        $this->initSessionEditFields();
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
        $this->session->load(['sessionExercises.exercise', 'documents', 'therapist']);
        $this->editingSession = false;
        $this->dispatch('notify', message: 'Session updated successfully.');
    }

    public function confirmDeleteSession(): void
    {
        $this->showDeleteConfirm = true;
    }

    public function cancelDeleteSession(): void
    {
        $this->showDeleteConfirm = false;
    }

    public function deleteSession(): void
    {
        app(ISessionService::class)->deleteSession($this->session);

        $this->redirect(
            Filament::getUrl()
            . '/patients/case?patient_id=' . $this->patient->id
            . '&case_id=' . $this->case->id
        );
    }
}
