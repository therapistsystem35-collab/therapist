<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Core\Auth\Actions\AdminResetUserPasswordAction;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Therapists\DTO\ResendTherapistActivationData;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Support\TherapistValidationRules;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Filament\Notifications\Notification;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * Admin therapist profile edit / activate / resend for TherapistDetails and Profile tab.
 *
 * Host must expose `$therapistId`, `$therapistUserId`, `$isActive`, `$accountStatus`,
 * `$canResendActivationLink`, `$updateAction`, `$therapistService`, `$resendActivationAction`,
 * `$therapistRepository`, `loadTherapist()`, and MapsTherapistDuplicateUserFields helpers.
 */
trait ManagesAdminTherapistProfile
{
    /** Suppresses realtime validation while programmatically filling editData in loadTherapist(). */
    protected bool $suppressEditRealtimeValidation = false;

    /** @var array<string, mixed> */
    public array $editData = [
        'therapist_id' => '',
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'email' => '',
        'phone' => '',
        'date_of_birth' => '',
        'type' => '',
        'license_nb' => '',
        'clinic_address' => '',
        'password' => '',
        'password_confirmation' => '',
    ];

    protected function rules(): array
    {
        return TherapistValidationRules::editRules($this->therapistUserId);
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return TherapistValidationRules::editMessages();
    }

    protected function validateAdminTherapistProfileRealtime(string $propertyName): void
    {
        if ($this->suppressEditRealtimeValidation) {
            return;
        }

        if (! str_starts_with($propertyName, 'editData.')) {
            return;
        }

        $this->validateOnly($propertyName);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTherapistData(array $data = []): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            Notification::make()
                ->title('Could not update therapist')
                ->body('Therapist context is missing. Please reload the page and try again.')
                ->danger()
                ->send();

            return;
        }

        $profile = $this->therapistRepository->find((int) $this->therapistId);

        if ($profile === null) {
            abort(404);
        }

        $this->authorize('update', $profile);

        // Accept the values pushed straight from the form so the update does not depend on
        // wire:model sync timing; only known keys are merged (therapist_id stays server-trusted).
        if ($data !== []) {
            $this->editData = array_merge(
                $this->editData,
                array_intersect_key($data, $this->editData),
            );
        }

        $this->editData['phone'] = app(PhoneE164Normalizer::class)->format($this->editData['phone']) ?? '';

        $this->validate();

        $dto = UpdateTherapistDTO::fromArray([
            'first_name' => $this->editData['first_name'],
            'middle_name' => $this->editData['middle_name'],
            'last_name' => $this->editData['last_name'],
            'email' => $this->editData['email'],
            'type' => $this->editData['type'],
            'license_nb' => $this->editData['license_nb'],
            'phone' => $this->editData['phone'],
            'date_of_birth' => $this->editData['date_of_birth'],
            'clinic_address' => $this->editData['clinic_address'],
        ]);

        try {
            $this->updateAction->execute(
                (int) $this->therapistId,
                $dto,
            );
        } catch (InvalidTherapistDataException $exception) {
            $this->notifyUpdateTherapistFailed($exception->getMessage());

            return;
        } catch (UniqueConstraintViolationException $exception) {
            $this->notifyUpdateTherapistFailed($this->duplicateUserFieldMessage($exception));

            return;
        } catch (Throwable $throwable) {
            report($throwable);

            $this->notifyUpdateTherapistFailed(
                'An unexpected error occurred while updating the therapist. Please try again.',
            );

            return;
        }

        $newPassword = trim((string) ($this->editData['password'] ?? ''));

        if ($newPassword !== '' && $this->therapistUserId !== null) {
            $user = User::query()->findOrFail($this->therapistUserId);
            app(AdminResetUserPasswordAction::class)->execute($user, $newPassword);
        }

        Notification::make()
            ->title('Therapist updated successfully')
            ->success()
            ->send();

        $this->dispatch('therapist-updated');

        // Reload the page so every info section reflects the freshly saved data.
        $this->redirect(
            TherapistDetails::getUrl(['therapist_id' => encrypt((int) $this->therapistId)]),
            navigate: true,
        );
    }

    private function notifyUpdateTherapistFailed(?string $message = null): void
    {
        Notification::make()
            ->title('Could not update therapist')
            ->body($message ?? 'Please correct the errors and try again.')
            ->danger()
            ->send();
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();

        if ($this->therapistId !== null && $this->therapistId > 0) {
            $this->loadTherapist($this->therapistId);
        }
    }

    public function setTherapistActive(int $therapistId, bool $isActive): void
    {
        if ($this->therapistId === null || $this->therapistId !== $therapistId) {
            return;
        }

        $profile = $this->therapistRepository->find($therapistId);

        if ($profile === null) {
            return;
        }

        $this->authorize('update', $profile);

        $this->therapistService->toggleTherapistStatus($therapistId, $isActive);

        $this->isActive = $isActive;
        $this->accountStatus = $isActive ? 'Active' : 'Suspended';

        Notification::make()
            ->title($isActive ? 'Therapist activated' : 'Therapist deactivated')
            ->status($isActive ? 'success' : 'warning')
            ->send();

        $this->dispatch('therapist-updated');
    }

    public function toggleTherapistActive(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->setTherapistActive($this->therapistId, ! $this->isActive);
    }

    public function resendActivationLink(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0 || ! $this->canResendActivationLink) {
            return;
        }

        $this->authorize('create', AccountActivationToken::class);

        try {
            $sent = $this->resendActivationAction->execute(new ResendTherapistActivationData(
                therapistId: (int) $this->therapistId,
                actorUserId: (int) auth()->id(),
            ));

            if (! $sent) {
                $this->notifyWarning('This therapist has already activated their account.');

                return;
            }

            $this->notifySuccess(
                'Activation link sent. The therapist will receive a WhatsApp message to set their password.',
            );

            $this->dispatch('therapist-updated');
        } catch (ActivationRateLimitException) {
            $this->notifyWarning(
                'Activation link already sent recently. Please wait before resending.',
            );
        } catch (MessageDeliveryException) {
            $this->notifyError(
                'Could not send activation link. WhatsApp delivery failed — please try again later.',
            );
        } catch (Throwable) {
            $this->notifyError(
                'Could not send activation link. Please try again.',
            );
        }
    }
}
