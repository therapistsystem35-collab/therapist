<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Livewire;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Sessions\DTO\UpdateSessionData;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Requests\SessionFormRules;
use App\Domains\Sessions\Services\SessionService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Patients\Concerns\GuardsClosedPhysioCase;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Inline treatment notes for a session (H6 Phase 7 child of CaseSessionPanel).
 */
final class SessionTreatmentSection extends Component
{
    use AuthorizesPhysioPatientAccess;
    use GuardsClosedPhysioCase;
    use NotifiesWithFilament;

    #[Locked]
    public int $patientId = 0;

    #[Locked]
    public int $caseId = 0;

    #[Locked]
    public int $sessionId = 0;

    public ?string $sessionTreatmentDraft = null;

    public bool $treatmentEditing = false;

    public bool $sessionTreatmentOpen = true;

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
    }

    #[On('session-updated')]
    public function refreshAfterSessionUpdated(): void
    {
        unset($this->session);
        $this->treatmentEditing = false;
        $this->sessionTreatmentDraft = null;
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

    public function saveTreatment(?string $draft = null): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $session = $this->ensureSession();
        $this->authorize('update', $session);

        // Client may pass the textarea value explicitly — nested Alpine `$wire`
        // under CaseSessionPanel is unreliable, and deferred wire:model can lag.
        if ($draft !== null) {
            $this->sessionTreatmentDraft = $draft;
        }

        $this->validate([
            'sessionTreatmentDraft' => SessionFormRules::treatmentRule(),
        ]);

        $treatment = $this->sessionTreatmentDraft === '' || $this->sessionTreatmentDraft === null
            ? null
            : $this->sessionTreatmentDraft;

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

        app(SessionService::class)->updateSession($session, $data);

        $this->sessionTreatmentDraft = null;
        $this->treatmentEditing = false;
        unset($this->session);
        $this->notifySuccess('Treatment notes saved.');
        // Do not dispatch to CaseSessionPanel here — a parent re-render remorphs this
        // nested island and Livewire throws "Snapshot missing". Edit-session modal
        // reloads treatment via initSessionEditFields() when opened.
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
        return view('filament.physio.patients.livewire.session-treatment-section');
    }
}
