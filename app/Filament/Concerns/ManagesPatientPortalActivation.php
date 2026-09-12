<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\PatientPortal\DTO\PatientPortalActivationContextData;
use App\Domains\PatientPortal\Enums\PortalAccessBadge;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Interface\Services\IUserAccountStatusService;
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
        $this->authorize('create', AccountActivationToken::class);
        $this->portalActivationRateLimitError = '';

        if ($this->patientPortalService->activationTargetHasClaimedAccount((int) $patient->id)) {
            $this->notifyActivationTargetAlreadyLoggedIn();

            return;
        }

        try {
            $sent = $this->patientPortalService->sendActivationLink(
                (int) $patient->id,
                trim($this->activationSendPhone),
                (int) auth()->id(),
            );

            if (! $sent) {
                $this->notifyActivationTargetAlreadyLoggedIn();

                return;
            }

            $this->syncActivationSendPhoneFromPatient();

            Notification::make()
                ->title('Activation link sent')
                ->body('The patient will receive a WhatsApp message with a link to set their password.')
                ->success()
                ->duration(4000)
                ->send();
        } catch (ActivationRateLimitException $exception) {
            $this->portalActivationRateLimitError = $exception->getMessage();
            $this->notifyActivationRateLimitExceeded($exception);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError('activationSendPhone', $messages[0] ?? 'Invalid phone number.');
            }
        }
    }

    public function resendActivationLinkFromMenu(): void
    {
        $patient = $this->resolvePatientForPortalActivation();

        if ($patient === null) {
            return;
        }

        $this->authorizePortalActivationSend($patient);
        $this->authorize('create', AccountActivationToken::class);
        $this->portalActivationRateLimitError = '';

        if ($this->patientPortalService->activationTargetHasClaimedAccount((int) $patient->id)) {
            $this->notifyActivationTargetAlreadyLoggedIn();

            return;
        }

        $context = $this->portalActivationContext;
        $phone = trim($context?->phone ?? '');

        if ($phone === '') {
            $phone = trim($this->activationSendPhone);
        }

        if ($phone === '') {
            return;
        }

        try {
            $sent = $this->patientPortalService->sendActivationLink(
                (int) $patient->id,
                $phone,
                (int) auth()->id(),
            );

            if (! $sent) {
                $this->notifyActivationTargetAlreadyLoggedIn();

                return;
            }

            $this->syncActivationSendPhoneFromPatient();

            Notification::make()
                ->title('Activation link sent')
                ->body('The patient will receive a WhatsApp message with a link to set their password.')
                ->success()
                ->duration(4000)
                ->send();
        } catch (ActivationRateLimitException $exception) {
            $this->portalActivationRateLimitError = $exception->getMessage();
            $this->notifyActivationRateLimitExceeded($exception);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Invalid phone number')
                ->body($exception->errors()['phone'][0] ?? 'Phone must be in E.164 format.')
                ->danger()
                ->duration(4000)
                ->send();
        }
    }

    protected function notifyActivationTargetAlreadyLoggedIn(): void
    {
        Notification::make()
            ->title('This patient has already logged in.')
            ->warning()
            ->duration(4000)
            ->send();
    }

    protected function notifyActivationRateLimitExceeded(ActivationRateLimitException $exception): void
    {
        $title = $exception->isSenderLimit()
            ? 'Activation send limit reached'
            : 'Patient activation limit reached';

        Notification::make()
            ->title($title)
            ->body($exception->getMessage())
            ->warning()
            ->duration(5000)
            ->send();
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

    public function getPortalAccessBadgeProperty(): PortalAccessBadge
    {
        $patient = $this->resolvePatientForPortalActivation();

        if ($patient === null) {
            return PortalAccessBadge::NotActivated;
        }

        return $this->patientPortalService->resolvePortalAccessBadge((int) $patient->id);
    }

    public function getCanSendPortalActivationProperty(): bool
    {
        $patient = $this->resolvePatientForPortalActivation();

        if ($patient?->user === null) {
            return false;
        }

        if ($this->patientPortalService->activationTargetHasClaimedAccount((int) $patient->id)) {
            return false;
        }

        $context = $this->portalActivationContext;

        if ($context === null || ! $context->showSection) {
            return false;
        }

        if (trim($context->phone) === '') {
            return false;
        }

        $targetUser = app(\App\Domains\PatientPortal\Interface\Services\IAccountActivationService::class)
            ->resolveActivationTargetUser($patient->user);

        return ! app(IUserAccountStatusService::class)->canReceiveActivationResend($targetUser);
    }

    public function getCanResendPortalActivationProperty(): bool
    {
        $patient = $this->resolvePatientForPortalActivation();

        if ($patient?->user === null) {
            return false;
        }

        if ($this->patientPortalService->activationTargetHasClaimedAccount((int) $patient->id)) {
            return false;
        }

        $targetUser = app(\App\Domains\PatientPortal\Interface\Services\IAccountActivationService::class)
            ->resolveActivationTargetUser($patient->user);

        return trim((string) ($targetUser->phone ?? '')) !== ''
            && app(IUserAccountStatusService::class)->canReceiveActivationResend($targetUser);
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
