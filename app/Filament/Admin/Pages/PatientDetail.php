<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\RemoveGuardianRelationshipAction;
use App\Domains\Patients\DTO\RemoveGuardianRelationshipData;
use App\Domains\Patients\DTO\Patient\AdminUpdatePatientIdentityData;
use App\Domains\Patients\Interface\Services\IAdminPatientService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Concerns\ManagesPatientPortalActivation;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use RuntimeException;
use UnitEnum;

class PatientDetail extends Page
{
    use ManagesPatientPortalActivation;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'MANAGEMENT';

    protected string $view = 'filament.admin.pages.patient-detail';

    protected static ?string $slug = 'patient-detail';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public string $encryptedPatientId = '';

    public bool $showDisableModal = false;

    public bool $showRemoveGuardianModal = false;

    public ?int $pendingRemoveGuardianPatientId = null;

    public bool $disableSubmitting = false;

    public bool $editingIdentity = false;

    public string $editFirstName = '';

    public string $editLastName = '';

    public string $editMiddleName = '';

    public string $editDob = '';

    public string $editGender = '';

    public string $editEmail = '';

    public string $editPhone = '';

    public string $editNationality = '';

    protected IAdminPatientService $service;

    public function boot(IAdminPatientService $service): void
    {
        $this->service = $service;
    }

    public function mount(): void
    {
        $encrypted = (string) request()->query('patient', '');

        if ($encrypted === '') {
            abort(404);
        }

        EncryptedId::decode($encrypted);

        $this->encryptedPatientId = $encrypted;

        if (request()->query('edit') === 'identity') {
            $this->startEditIdentity();
        }

        $this->syncActivationSendPhoneFromPatient();
    }

    public function getTitle(): string
    {
        return 'Patient details';
    }

    public function getBreadcrumbs(): array
    {
        return [
            Patients::getUrl(panel: 'admin') => 'Patients',
            null => 'Details',
        ];
    }

    public function disableAccount(): void
    {
        $this->setAccountActive(false, 'Patient account disabled');
    }

    public function enableAccount(): void
    {
        $this->setAccountActive(true, 'Patient account enabled');
    }

    public function confirmDisableAccount(): void
    {
        $this->disableAccount();
    }

    protected function resolvePatientForPortalActivation(): ?Patient
    {
        if ($this->encryptedPatientId === '') {
            return null;
        }

        $patientId = EncryptedId::decode($this->encryptedPatientId);
        $user = $this->service->find($patientId);

        return $user?->patients->firstWhere('id', $patientId);
    }

    protected function authorizePortalActivationSend(Patient $patient): void
    {
        abort_unless(auth()->user()?->role === \App\Domains\Users\Enums\UserRole::Admin, 403);
    }

    public function startEditIdentity(): void
    {
        $user = $this->resolveUser();

        if ($user === null) {
            return;
        }

        $this->editFirstName = (string) ($user->first_name ?? '');
        $this->editLastName = (string) ($user->last_name ?? '');
        $this->editMiddleName = (string) ($user->middle_name ?? '');
        $this->editDob = $user->date_of_birth?->format('Y-m-d') ?? '';
        $this->editGender = $this->formatGenderForEdit($user->gender);
        $this->editEmail = (string) ($user->email ?? '');
        $this->editPhone = (string) ($user->phone ?? '');

        $this->editNationality = (string) ($user->nationality ?? '');
        $this->editingIdentity = true;
    }

    public function saveIdentity(): void
    {
        $user = $this->resolveUser();

        if ($user === null) {
            return;
        }

        $this->validate([
            'editFirstName' => ['required', 'string', 'max:100'],
            'editLastName' => ['required', 'string', 'max:100'],
            'editMiddleName' => ['nullable', 'string', 'max:100'],
            'editDob' => ['required', 'date', 'before:today'],
            'editGender' => ['required', 'in:Male,Female'],
            'editEmail' => ['nullable', 'email', 'max:255'],
            'editPhone' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'editNationality' => ['nullable', 'string', 'max:100'],
        ], [
            'editPhone.regex' => 'Phone must start with + followed by digits (e.g. +9613000001).',
        ]);

        $patientRecordId = EncryptedId::decode($this->encryptedPatientId);

        try {
            $this->service->updateIdentity((int) $user->id, new AdminUpdatePatientIdentityData(
                firstName: $this->editFirstName,
                lastName: $this->editLastName,
                middleName: $this->editMiddleName !== '' ? $this->editMiddleName : null,
                dateOfBirth: $this->editDob,
                gender: $this->editGender,
                email: $this->editEmail !== '' ? $this->editEmail : null,
                phone: $this->editPhone !== '' ? $this->editPhone : null,
                nationality: $this->editNationality !== '' ? $this->editNationality : null,
            ), $patientRecordId);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'Email already in use by another account.') {
                $this->addError('editEmail', $exception->getMessage());

                return;
            }

            if ($exception->getMessage() === 'Phone already in use by another account.') {
                $this->addError('editPhone', $exception->getMessage());

                return;
            }

            throw $exception;
        }

        $this->editingIdentity = false;
        $this->resetIdentityEditFields();

        Notification::make()
            ->title('Patient identity updated')
            ->success()
            ->duration(3000)
            ->send();
    }

    public function cancelEditIdentity(): void
    {
        $this->editingIdentity = false;
        $this->resetIdentityEditFields();
        $this->resetValidation();
    }

    public function openRemoveGuardianModal(int $guardianPatientId): void
    {
        abort_unless(auth()->user()?->role === \App\Domains\Users\Enums\UserRole::Admin, 403);

        $this->pendingRemoveGuardianPatientId = $guardianPatientId;
        $this->showRemoveGuardianModal = true;
    }

    public function cancelRemoveGuardianRelationship(): void
    {
        $this->showRemoveGuardianModal = false;
        $this->pendingRemoveGuardianPatientId = null;
    }

    public function confirmRemoveGuardianRelationship(): void
    {
        abort_unless(auth()->user()?->role === \App\Domains\Users\Enums\UserRole::Admin, 403);

        if ($this->pendingRemoveGuardianPatientId === null) {
            return;
        }

        app(RemoveGuardianRelationshipAction::class)->execute(new RemoveGuardianRelationshipData(
            guardianPatientId: $this->pendingRemoveGuardianPatientId,
            actorUserId: (int) auth()->id(),
        ));

        $this->showRemoveGuardianModal = false;
        $this->pendingRemoveGuardianPatientId = null;

        Notification::make()
            ->title('Guardian relationship removed')
            ->success()
            ->duration(3000)
            ->send();
    }

    protected function getViewData(): array
    {
        $patientId = $this->encryptedPatientId !== ''
            ? EncryptedId::decode($this->encryptedPatientId)
            : 0;

        $user = $patientId > 0 ? $this->service->find($patientId) : null;
        $contextPatient = $this->resolveContextPatient($user, $patientId);
        $firstPatient = $user?->patients->first();
        $statusPatient = $contextPatient ?? $firstPatient;

        $patientName = $user !== null
            ? trim(($user->first_name ?? '').' '.($user->last_name ?? ''))
            : '';
        $dob = $user?->date_of_birth;
        $createdAt = $statusPatient?->created_at;
        $createdByUser = $firstPatient?->therapist?->user;
        $createdByName = $createdByUser !== null
            ? trim(($createdByUser->first_name ?? '').' '.($createdByUser->last_name ?? ''))
            : '';

        $genderLabel = match (strtolower((string) ($user?->gender ?? ''))) {
            'male' => 'Male',
            'female' => 'Female',
            default => $user?->gender,
        };

        $portalActivated = $patientId > 0 && $this->patientPortalService->hasCompletedActivation($patientId);
        $activationContext = $patientId > 0
            ? $this->patientPortalService->activationContext($patientId)
            : null;
        $portalPending = ! $portalActivated && (
            $user?->portal_enabled_at !== null
            || $activationContext?->lastSentAtIso !== null
        );

        $guardianLinks = $contextPatient !== null
            ? GuardianPatient::query()
                ->where('patient_id', $contextPatient->id)
                ->with('guardianUser')
                ->get()
            : collect();

        return array_merge([
            'user' => $user,
            'contextPatient' => $contextPatient,
            'patientId' => $patientId,
            'patient' => [
                'name' => $patientName !== '' ? $patientName : '—',
                'initials' => $this->userInitials($user),
                'file_no' => $contextPatient?->file_no ?? '—',
                'discipline' => $contextPatient?->therapist?->type?->value,
                'status' => $statusPatient === null ? null : ($statusPatient->is_active ? 'Active' : 'Disabled'),
                'is_active' => (bool) ($statusPatient?->is_active),
                'date_of_birth' => $dob !== null ? $dob->format('M d, Y') : null,
                'age' => $dob !== null ? $dob->age : null,
                'gender' => $genderLabel ?? '—',
                'phone' => $user?->phone,
                'email' => $user?->email,
                'nationality' => $user?->nationality,
                'created_on' => $createdAt !== null ? $createdAt->format('M d, Y') : null,
            ],
            'account' => [
                'status' => $statusPatient === null ? null : ($statusPatient->is_active ? 'Active' : 'Disabled'),
                'account_type' => 'Patient',
                'portal_access' => 'Not yet activated',
                'created_by' => $createdByName !== '' ? $createdByName : null,
                'created_on' => $createdAt !== null ? $createdAt->format('M d, Y') : null,
                'has_claimed_account' => $portalActivated,
                'portal_pending' => $portalPending,
                'portal_enabled_at' => $user?->portal_enabled_at,
            ],
            'guardianLinks' => $guardianLinks,
        ], $this->portalActivationViewData());
    }

    private function setAccountActive(bool $active, string $toastTitle): void
    {
        if ($this->encryptedPatientId === '') {
            return;
        }

        $patientId = EncryptedId::decode($this->encryptedPatientId);

        $this->service->setActiveStatus($patientId, $active);

        $this->showDisableModal = false;
        $this->disableSubmitting = false;

        Notification::make()
            ->title($toastTitle)
            ->success()
            ->duration(3000)
            ->send();

        $this->dispatch('close-disable-patient-modal');
    }

    private function resolveUser(): ?User
    {
        if ($this->encryptedPatientId === '') {
            return null;
        }

        return $this->service->find(EncryptedId::decode($this->encryptedPatientId));
    }

    private function resolveContextPatient(?User $user, int $patientId): ?Patient
    {
        if ($user === null || $patientId <= 0) {
            return null;
        }

        return $user->patients->firstWhere('id', $patientId);
    }

    private function resetIdentityEditFields(): void
    {
        $this->editFirstName = '';
        $this->editLastName = '';
        $this->editMiddleName = '';
        $this->editDob = '';
        $this->editGender = '';
        $this->editEmail = '';
        $this->editPhone = '';
        $this->editNationality = '';
    }

    private function formatGenderForEdit(?string $gender): string
    {
        return match (strtolower((string) $gender)) {
            'male' => 'Male',
            'female' => 'Female',
            default => '',
        };
    }

    private function userInitials(?User $user): string
    {
        if ($user === null) {
            return '—';
        }

        $first = mb_substr((string) ($user->first_name ?? ''), 0, 1);
        $last = mb_substr((string) ($user->last_name ?? ''), 0, 1);
        $initials = mb_strtoupper($first.$last);

        return $initials !== '' ? $initials : '—';
    }
}
