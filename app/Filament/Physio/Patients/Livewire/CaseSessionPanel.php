<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Livewire;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Domains\Finance\Services\TransactionService;
use App\Domains\Finance\Support\CurrencyHelper;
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
use App\Filament\Physio\Patients\Concerns\ManagesSessionPanelExercises;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class CaseSessionPanel extends Component
{
    use AuthorizesPhysioPatientAccess;
    use GuardsClosedPhysioCase;
    use ManagesSessionPanelExercises;
    use NotifiesWithFilament;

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

    public bool $showDeleteSessionModal = false;

    public string $deleteSessionConfirmText = '';

    /** B1: mount exercise-log modal only after first open. */
    public bool $exerciseLogModalMounted = false;

    /** B1: mount payment modal only after first open. */
    public bool $paymentModalMounted = false;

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

        $this->encryptedPatientId = EncryptedId::encode($this->patientId);
        $this->encryptedCaseId = EncryptedId::encode($this->caseId);
        $this->encryptedSessionId = EncryptedId::encode($this->sessionId);

        $this->initSessionEditFields($session);

        $this->dispatch('session-panel-mounted', sessionId: $this->sessionId);
    }

    public function ensureExerciseLogModalMounted(): void
    {
        $this->exerciseLogModalMounted = true;
    }

    public function ensurePaymentModalMounted(): void
    {
        $this->paymentModalMounted = true;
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

        $session->load(['sessionExercises.exercise', 'therapist']);

        return $session;
    }

    /**
     * Derived Session Fees payment total for this session day (patient_id + session_date).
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

        return app(TransactionService::class)->sumSessionPayments(
            $this->therapistUserId(),
            (int) $patient->id,
            $session->session_date->format('Y-m-d'),
        );
    }

    /**
     * Format a session payment total in USD (session fees are always stored in USD).
     */
    protected function formatSessionPaymentTotal(float $storageAmount): string
    {
        return CurrencyHelper::symbol('USD').number_format($storageAmount, 2, '.', ',');
    }

    #[On('session-payment-recorded')]
    public function refreshSessionPaymentSummary(): void
    {
        unset($this->sessionPaymentSummary);
    }

    #[On('session-treatment-updated')]
    public function refreshSessionAfterTreatmentUpdate(): void
    {
        unset($this->session);
        $this->initSessionEditFields();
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

    public function saveSession(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-edit-session-modal');

            return;
        }

        $session = $this->ensureSession();
        $this->authorize('update', $session);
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
            SessionFormRules::sharedSessionFieldMessages('sessionEdit'),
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

        app(SessionService::class)->updateSession($session, $data);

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
        $this->authorize('delete', $session);

        app(SessionService::class)->deleteSession($session);

        $this->notifySuccess('Session deleted successfully.');
        $this->showDeleteSessionModal = false;
        $this->deleteSessionConfirmText = '';
        $this->dispatch('session-deleted', sessionId: $session->id);
    }

    /**
     * Mutating-method guard. Re-fetches the WorkoutSession via the
     * computed property and aborts cleanly when the record is gone
     * (e.g. concurrent delete). Use this in every method that
     * persists changes — never trust the wire payload to still
     * resolve to the live row.
     */
    protected function ensureSession(): WorkoutSession
    {
        $session = $this->session;
        if ($session === null) {
            abort(404);
        }

        return $session;
    }

    public function render(): View
    {
        return view('filament.physio.patients.livewire.case-session-panel');
    }
}
