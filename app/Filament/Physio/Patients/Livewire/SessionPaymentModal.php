<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Livewire;

use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\SessionService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Patients\Concerns\GuardsClosedPhysioCase;
use App\Filament\Physio\Patients\Concerns\RecordsSessionPayment;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

final class SessionPaymentModal extends Component
{
    use AuthorizesPhysioPatientAccess;
    use GuardsClosedPhysioCase;
    use NotifiesWithFilament;
    use RecordsSessionPayment;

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

    /** @var array{amount: string, transactionDate: string} */
    public array $paymentForm = [
        'amount' => '',
        'transactionDate' => '',
    ];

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

        $this->resetPaymentForm();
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

    public function resetPaymentForm(): void
    {
        $this->resetValidation();
        $session = $this->session;
        $this->paymentForm = [
            'amount' => '',
            'transactionDate' => $session?->session_date?->format('Y-m-d') ?? '',
        ];
    }

    /**
     * Open path: Livewire event from the session panel toolbar, or a direct
     * wire call. Asserts the case is open, resets the form, then dispatches
     * a browser event Alpine uses to show the modal (distinct name so this
     * #[On] handler is not re-entered).
     */
    #[On('open-session-payment-modal')]
    public function preparePaymentModal(mixed $sessionId = null): void
    {
        if ($sessionId !== null && (int) $sessionId !== $this->sessionId) {
            return;
        }

        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $this->resetPaymentForm();
        $this->dispatch('session-payment-modal-opened', sessionId: $this->sessionId);
    }

    /**
     * Browser/Alpine save path. Never use nested Alpine $wire — it binds CaseSessionPanel.
     */
    #[On('save-session-payment')]
    public function saveSessionPaymentFromClient(mixed $sessionId = null, mixed $amount = null, mixed $transactionDate = null): void
    {
        if ($sessionId !== null && (int) $sessionId !== $this->sessionId) {
            return;
        }

        $this->saveSessionPayment(
            $amount !== null ? (string) $amount : null,
            $transactionDate !== null ? (string) $transactionDate : null,
        );
    }

    /**
     * @param  string|null  $amount  Alpine-owned field (avoids nested wire.set onto CaseSessionPanel)
     * @param  string|null  $transactionDate  Alpine-owned field
     */
    public function saveSessionPayment(?string $amount = null, ?string $transactionDate = null): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatchPaymentSaveFinished();

            return;
        }

        if ($amount !== null) {
            $this->paymentForm['amount'] = $amount;
        }

        if ($transactionDate !== null) {
            $this->paymentForm['transactionDate'] = $transactionDate;
        }

        $session = $this->ensureSession();
        $this->authorize('update', $session);
        $this->authorize('create', Transaction::class);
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
            $this->dispatchPaymentSaveFinished();
            throw $e;
        }

        try {
            $storageAmount = $this->resolvePaymentStorageAmount($this->paymentForm['amount']);
        } catch (ValidationException $e) {
            $mapped = ValidationException::withMessages([
                'paymentForm.amount' => $e->errors()['amount'] ?? [$this->paymentStorageAmountFailureMessage()],
            ]);
            $this->notifyPaymentValidationFailure($mapped);
            $this->dispatchPaymentSaveFinished();
            throw $mapped;
        }

        $sessionDate = $session->session_date->format('Y-m-d');
        $recorded = $this->recordSessionPayment(
            patientId: (int) $patient->id,
            patientName: $patient->fullName() ?? '',
            sessionDate: $sessionDate,
            storageAmount: $storageAmount,
            transactionDate: $this->paymentForm['transactionDate'],
            failureTitle: 'Payment could not be recorded',
        );

        if (! $recorded) {
            $this->dispatchPaymentSaveFinished();

            return;
        }

        $this->resetPaymentForm();
        $this->notifySuccess('Payment recorded successfully.');
        $this->dispatch('session-payment-recorded');
        $this->dispatch('close-session-payment-modal');
        $this->dispatchPaymentSaveFinished();
    }

    private function dispatchPaymentSaveFinished(): void
    {
        $this->dispatch('session-payment-save-finished', sessionId: $this->sessionId);
    }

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
        return view('filament.physio.patients.livewire.session-payment-modal');
    }
}
