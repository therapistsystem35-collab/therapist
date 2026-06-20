<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\PatientPortal\DTO\PatientPortalActivationContextData;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\Patients\Models\Patient;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

trait ManagesPatientPortalActivation
{
    public string $activationSendPhone = '';

    public string $portalActivationRateLimitError = '';

    protected IPatientPortalService $patientPortalService;

    public function bootManagesPatientPortalActivation(IPatientPortalService $patientPortalService): void
    {
        $this->patientPortalService = $patientPortalService;
    }

    abstract protected function resolvePatientForPortalActivation(): ?Patient;

    abstract protected function authorizePortalActivationSend(Patient $patient): void;

    public function sendActivationLink(): void
    {
        $patient = $this->resolvePatientForPortalActivation();

        if ($patient === null) {
            return;
        }

        $this->authorizePortalActivationSend($patient);
        $this->portalActivationRateLimitError = '';

        try {
            $this->patientPortalService->sendActivationLink(
                (int) $patient->id,
                trim($this->activationSendPhone),
                (int) auth()->id(),
            );

            $this->syncActivationSendPhoneFromPatient();

            Notification::make()
                ->title('Activation link sent')
                ->body('The patient will receive an SMS with a link to set their password.')
                ->success()
                ->duration(4000)
                ->send();
        } catch (ActivationRateLimitException $exception) {
            $this->portalActivationRateLimitError = $exception->getMessage();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError('activationSendPhone', $messages[0] ?? 'Invalid phone number.');
            }
        }
    }

    public function getPortalActivationContextProperty(): ?PatientPortalActivationContextData
    {
        $patient = $this->resolvePatientForPortalActivation();

        if ($patient === null) {
            return null;
        }

        return $this->patientPortalService->activationContext((int) $patient->id);
    }

    public function getPortalActivationCompleteProperty(): bool
    {
        $patient = $this->resolvePatientForPortalActivation();

        if ($patient === null) {
            return false;
        }

        return $this->patientPortalService->hasCompletedActivation((int) $patient->id);
    }

    protected function syncActivationSendPhoneFromPatient(): void
    {
        $context = $this->portalActivationContext;

        if ($context === null) {
            return;
        }

        $this->activationSendPhone = $context->phone;
    }

    /**
     * @return array{portalActivation: PatientPortalActivationContextData|null}
     */
    protected function portalActivationViewData(): array
    {
        return [
            'portalActivation' => $this->portalActivationContext,
        ];
    }
}
