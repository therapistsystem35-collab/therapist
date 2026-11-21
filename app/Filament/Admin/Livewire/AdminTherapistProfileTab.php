<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Therapists\Actions\ResendTherapistActivationAction;
use App\Domains\Therapists\Actions\SetTherapistPatientIdentityPermissionAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\SetTherapistPatientIdentityPermissionData;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Domains\Therapists\Services\TherapistService;
use App\Filament\Admin\Concerns\ManagesAdminTherapistProfile;
use App\Filament\Concerns\MapsTherapistDuplicateUserFields;
use App\Filament\Concerns\NotifiesWithFilament;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class AdminTherapistProfileTab extends Component
{
    use ManagesAdminTherapistProfile;
    use MapsTherapistDuplicateUserFields;
    use NotifiesWithFilament;

    public ?int $therapistId = null;

    public ?int $therapistUserId = null;

    public string $therapistName = '';

    public string $therapistEmail = '';

    public bool $isActive = true;

    public string $accountStatus = '';

    public bool $canResendActivationLink = false;

    public bool $therapistHasKnownPassword = false;

    /** Admin switch "Can edit patient identity" (therapist_profiles.can_edit_patient_identity). */
    public bool $canEditPatientIdentity = false;

    public string $phone = '';

    public string $specialty = '';

    public string $registrationDate = '';

    public string $lastLoginAt = '—';

    protected UpdateTherapistAction $updateAction;

    protected TherapistService $therapistService;

    protected ResendTherapistActivationAction $resendActivationAction;

    protected TherapistRepository $therapistRepository;

    public function boot(
        UpdateTherapistAction $updateAction,
        TherapistService $therapistService,
        ResendTherapistActivationAction $resendActivationAction,
        TherapistRepository $therapistRepository,
    ): void {
        $this->updateAction = $updateAction;
        $this->therapistService = $therapistService;
        $this->resendActivationAction = $resendActivationAction;
        $this->therapistRepository = $therapistRepository;
    }

    public function mount(int $therapistId): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->therapistId = $therapistId;
        $this->loadTherapist($therapistId);
    }

    #[On('therapist-updated')]
    public function handleTherapistUpdated(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->loadTherapist($this->therapistId);
    }

    #[On('open-admin-edit-therapist')]
    public function handleOpenEditTherapist(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->resetEditForm();
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        $this->validateAdminTherapistProfileRealtime($propertyName);
    }

    public function setPatientIdentityPermission(bool $enabled): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $profile = $this->therapistRepository->find($this->therapistId);

        if ($profile === null) {
            return;
        }

        $this->authorize('update', $profile);

        $this->canEditPatientIdentity = app(SetTherapistPatientIdentityPermissionAction::class)->execute(
            new SetTherapistPatientIdentityPermissionData(
                therapistProfileId: (int) $profile->id,
                enabled: $enabled,
                actorUserId: auth()->id() !== null ? (int) auth()->id() : null,
            ),
        );

        $this->notifySuccess($this->canEditPatientIdentity
            ? 'Patient identity editing allowed'
            : 'Patient identity locked');
    }

    public function render(): View
    {
        return view('filament.admin.livewire.admin-therapist-profile-tab');
    }

    protected function loadTherapist(int $therapistId): void
    {
        $this->suppressEditRealtimeValidation = true;

        try {
            $detail = app(TherapistAdminDetailService::class)->execute($therapistId);

            if ($detail === null) {
                abort(404);
            }

            $this->authorize('view', app(TherapistRepository::class)->findById($therapistId));

            $this->therapistUserId = $detail->therapistUserId;
            $this->therapistHasKnownPassword = $detail->therapistHasKnownPassword;
            $this->therapistName = $detail->therapistName;
            $this->therapistEmail = $detail->therapistEmail;
            $this->isActive = $detail->isActive;
            $this->canResendActivationLink = $detail->canResendActivationLink;
            $this->accountStatus = $detail->accountStatus;
            $this->specialty = $detail->specialty;
            $this->registrationDate = $detail->registrationDate;
            $this->lastLoginAt = $detail->lastLoginAt;
            $this->phone = $detail->phone;
            $this->editData = $detail->editData;
            $this->canEditPatientIdentity = $detail->canEditPatientIdentity;
        } finally {
            $this->suppressEditRealtimeValidation = false;
        }
    }
}
